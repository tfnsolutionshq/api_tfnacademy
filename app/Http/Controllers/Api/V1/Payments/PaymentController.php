<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Actions\Applications\LookupApplicationStatus;
use App\Actions\Payments\GeneratePaymentReceiptPdf;
use App\Actions\Payments\InitiatePayment;
use App\Actions\Payments\LookupPaymentStatus;
use App\Actions\Payments\MarkTransferMade;
use App\Actions\Payments\RenewPayment;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Payments\LookupPaymentStatusRequest;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\TransferActionRequest;
use App\Http\Resources\Payments\PaymentReceiptUrlResource;
use App\Http\Resources\Payments\PaymentResource;
use App\Models\IdempotencyKey;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentController extends ApiController
{
    /**
     * Initiate an online or bank-transfer payment for an eligible application.
     *
     * Public endpoint (no permission required). Reserves a cohort seat atomically.
     * Send the applicant's email or status token; required once `tfn.require_payment_proof` is on.
     * Accepts an optional Idempotency-Key header for safe replay.
     */
    public function store(
        string $reference,
        StorePaymentRequest $request,
        InitiatePayment $action,
        LookupApplicationStatus $lookupApplication,
    ): JsonResponse {
        $normalizedRef = strtoupper(trim($reference));
        $idempotencyKey = $this->resolveIdempotencyKey($request);
        $requestHash = $idempotencyKey !== null
            ? $this->computeRequestHash($normalizedRef, $request)
            : null;

        // A replay returns the saved response without reaching the action, so ownership is checked here.
        if ($idempotencyKey !== null && config('tfn.require_payment_proof')) {
            $lookupApplication->handle($normalizedRef, $request->applicantEmail(), $request->statusToken());
        }

        if ($idempotencyKey !== null && $requestHash !== null) {
            $existing = IdempotencyKey::query()
                ->where('route', 'api.v1.applications.payments.store')
                ->where('key', $idempotencyKey)
                ->where('expires_at', '>', now('UTC'))
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new ConflictHttpException('Idempotency-Key has already been used with a different payload.');
                }

                return response()->json($existing->response_body, $existing->response_status);
            }
        }

        $result = $action->handle(
            applicationReference: $normalizedRef,
            method: $request->paymentMethod(),
            promoCodeString: $request->promoCode(),
            callbackUrl: $request->callbackUrl(),
            email: $request->applicantEmail(),
            token: $request->statusToken(),
        );

        $response = $this->created(new PaymentResource($result));

        if ($idempotencyKey !== null) {
            /** @var array<string, mixed>|null $payload */
            $payload = $response->getData(true);

            if (is_array($payload)) {
                IdempotencyKey::query()->updateOrCreate(
                    [
                        'route' => 'api.v1.applications.payments.store',
                        'key' => $idempotencyKey,
                    ],
                    [
                        'request_hash' => $requestHash,
                        'response_status' => 201,
                        'response_body' => $payload,
                        'expires_at' => now('UTC')->addHours(24),
                    ],
                );
            }
        }

        return $response;
    }

    /**
     * Look up a payment's status using its reference and applicant email or verification token.
     *
     * Public endpoint (no permission required). Second-factor protected like applications.
     */
    public function show(
        string $reference,
        LookupPaymentStatusRequest $request,
        LookupPaymentStatus $action,
    ): JsonResponse {
        $payment = $action->handle(
            reference: $reference,
            email: $request->applicantEmail(),
            token: $request->statusToken(),
        );

        return $this->ok(new PaymentResource($payment));
    }

    /**
     * Mark a pending bank-transfer payment as awaiting verification.
     *
     * Public endpoint (no permission required). Never marks a payment as paid.
     */
    public function transferMade(
        string $reference,
        TransferActionRequest $request,
        MarkTransferMade $action,
    ): JsonResponse {
        $payment = $action->handle(
            paymentReference: $reference,
            email: $request->applicantEmail(),
            token: $request->statusToken(),
        );

        return $this->ok(new PaymentResource($payment));
    }

    /**
     * Renew an expired bank-transfer payment window with a new narration.
     *
     * Public endpoint (no permission required). Re-reserves a cohort seat atomically.
     */
    public function renew(
        string $reference,
        TransferActionRequest $request,
        RenewPayment $action,
    ): JsonResponse {
        $payment = $action->handle(
            paymentReference: $reference,
            email: $request->applicantEmail(),
            token: $request->statusToken(),
        );

        return $this->ok(new PaymentResource($payment));
    }

    /**
     * Issue a signed expiring download URL for a paid payment's PDF receipt.
     *
     * Public endpoint (no permission required). Second-factor protected; paid payments only.
     */
    public function receipt(
        string $reference,
        LookupPaymentStatusRequest $request,
        LookupPaymentStatus $lookup,
        GeneratePaymentReceiptPdf $generateReceiptPdf,
    ): JsonResponse {
        $payment = $lookup->handle(
            reference: $reference,
            email: $request->applicantEmail(),
            token: $request->statusToken(),
        );

        if ($payment->status !== PaymentStatus::Paid) {
            throw new ConflictHttpException('Receipt is only available for paid payments.');
        }

        $generateReceiptPdf->handle($payment);

        $expiresAt = CarbonImmutable::now('UTC')->addMinutes(15);
        $url = URL::temporarySignedRoute(
            'api.v1.payments.receipt.download',
            $expiresAt,
            ['reference' => $payment->reference],
        );

        return $this->ok(new PaymentReceiptUrlResource([
            'reference' => $payment->reference,
            'url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
        ]));
    }

    /**
     * Stream a paid payment's PDF receipt via a valid, unexpired signed URL.
     *
     * Public signed endpoint (validated by Laravel signed middleware).
     */
    public function downloadReceipt(
        string $reference,
        GeneratePaymentReceiptPdf $generateReceiptPdf,
    ): Response {
        $payment = Payment::query()
            ->where('reference', strtoupper(trim($reference)))
            ->firstOrFail();

        if ($payment->status !== PaymentStatus::Paid) {
            throw new ConflictHttpException('Receipt is only available for paid payments.');
        }

        $path = $generateReceiptPdf->handle($payment);
        $disk = (string) config('filesystems.default', 'local');
        $content = Storage::disk($disk)->get($path);

        if (! is_string($content)) {
            throw new NotFoundHttpException('Receipt file could not be found.');
        }

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="tfn-receipt-%s.pdf"', $payment->reference),
        ]);
    }

    private function resolveIdempotencyKey(StorePaymentRequest $request): ?string
    {
        $raw = $request->header('Idempotency-Key');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' ? substr($trimmed, 0, 128) : null;
    }

    private function computeRequestHash(string $normalizedRef, StorePaymentRequest $request): string
    {
        $payload = [
            'reference' => $normalizedRef,
            'method' => $request->paymentMethod()->value,
            'promo_code' => $request->promoCode() !== null ? strtoupper($request->promoCode()) : null,
            'callback_url' => $request->callbackUrl(),
        ];

        return hash('sha256', (string) json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
