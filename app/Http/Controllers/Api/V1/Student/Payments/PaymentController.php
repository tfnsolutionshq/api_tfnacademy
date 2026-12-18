<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Payments;

use App\Actions\Applications\Payments\CancelCashClaim;
use App\Actions\Applications\Payments\ReplayByIdempotencyKey;
use App\Actions\Applications\Payments\StartPayment;
use App\Actions\Audit\RecordAuditLog;
use App\Actions\Payments\GeneratePaymentReceiptPdf;
use App\Actions\Payments\MarkTransferMade;
use App\Actions\Student\Shared\ListOwnPayments;
use App\Actions\Student\Shared\OwnRecords;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Payments\StartPaymentRequest;
use App\Http\Resources\Student\Payments\OwnPaymentResource;
use App\Models\Payment;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class PaymentController extends ApiController
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * My payment history. Requires permission: student-payments.view.
     */
    public function index(Request $request, ListOwnPayments $list): AnonymousResourceCollection
    {
        return OwnPaymentResource::collection(
            ListQuery::paginate($list->query($this->student($request)), $request, $list->definition()),
        );
    }

    /**
     * Start an online or transfer payment, or declare cash. Accepts an Idempotency-Key header.
     * Requires permission: student-payments.create.
     */
    public function store(string $reference, StartPaymentRequest $request, StartPayment $action, ReplayByIdempotencyKey $replay): JsonResponse
    {
        $student = $this->student($request);
        $application = $this->own->applications($student)->where('reference', strtoupper(trim($reference)))->firstOrFail();
        $method = PaymentMethod::from((string) $request->validated('method'));

        return $replay->handle(
            'student.payments.store',
            "{$student->id}|{$application->id}",
            $request->header('Idempotency-Key'),
            $method->value,
            function () use ($action, $application, $method, $request, $student): JsonResponse {
                $result = $action->handle($application, $method, $request->validated('callback_url'), $student, $request->ip(), $request->userAgent());
                $resource = (new OwnPaymentResource($result['payment']->load(['application', 'promoCode'])))->withCheckout($result['authorization_url']);

                return $resource->response()->setStatusCode($result['created'] ? 201 : 200);
            },
        );
    }

    /**
     * Report that the bank transfer has been sent. Requires permission: student-payments.create.
     */
    public function transferMade(string $reference, Request $request, MarkTransferMade $action, RecordAuditLog $audit): OwnPaymentResource
    {
        $payment = $this->find($reference, $request);
        $before = $payment->status;
        $updated = $action->handle($payment->reference);

        if ($updated->status !== $before) {
            $audit->handle($this->student($request), 'payment.transfer_reported', $updated, ['reference' => $updated->reference], $request->ip(), $request->userAgent());
        }

        return new OwnPaymentResource($updated);
    }

    /**
     * Cancel an unconfirmed cash payment. Requires permission: student-payments.create.
     */
    public function cancel(string $reference, Request $request, CancelCashClaim $action): OwnPaymentResource
    {
        $payment = $action->handle($this->find($reference, $request), $this->student($request), $request->ip(), $request->userAgent());

        return new OwnPaymentResource($payment->load(['application', 'promoCode']));
    }

    /**
     * Short-lived download link for a confirmed payment's receipt. Requires permission: student-payments.view.
     */
    public function receipt(string $reference, Request $request, GeneratePaymentReceiptPdf $generate): JsonResponse
    {
        $payment = $this->find($reference, $request);

        if ($payment->status !== PaymentStatus::Paid) {
            throw new AccessDeniedHttpException('A receipt is only available once the payment is confirmed.');
        }

        $generate->handle($payment);
        $expiresAt = CarbonImmutable::now('UTC')->addMinutes(15);

        return response()->json(['data' => [
            'reference' => $payment->reference,
            'url' => URL::temporarySignedRoute('api.v1.payments.receipt.download', $expiresAt, ['reference' => $payment->reference]),
            'expires_at' => $expiresAt->toIso8601String(),
        ]]);
    }

    /** Someone else's payment looks exactly like a missing one. */
    private function find(string $reference, Request $request): Payment
    {
        return $this->own->payments($this->student($request))->where('reference', strtoupper(trim($reference)))->firstOrFail();
    }

    private function student(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
