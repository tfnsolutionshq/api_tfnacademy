<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Applicant\Payments;

use App\Actions\Applications\LookupApplicationStatus;
use App\Actions\Applications\Payments\CancelCashClaim;
use App\Actions\Applications\Payments\ReplayByIdempotencyKey;
use App\Actions\Applications\Payments\StartPayment;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Applicant\Payments\DeclareCashRequest;
use App\Http\Requests\Applications\LookupApplicationStatusRequest;
use App\Http\Resources\Applicant\Payments\OwnPaymentResource;
use App\Models\Application;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;

/**
 * Cash claims without an account: every call proves ownership with the application's email or status token.
 */
class CashClaimController extends ApiController
{
    public function __construct(private readonly LookupApplicationStatus $lookup) {}

    /**
     * Declare that the fee will be paid in cash. Accepts an Idempotency-Key header.
     */
    public function store(string $reference, DeclareCashRequest $request, StartPayment $action, ReplayByIdempotencyKey $replay): JsonResponse
    {
        $application = $this->find($reference, $request);

        return $replay->handle(
            'applicant.payments.store',
            $application->id,
            $request->header('Idempotency-Key'),
            'cash',
            function () use ($action, $application, $request): JsonResponse {
                $result = $action->handle($application, PaymentMethod::Cash, ip: $request->ip(), userAgent: $request->userAgent());

                return (new OwnPaymentResource($result['payment']->load(['application', 'promoCode'])))
                    ->response()->setStatusCode($result['created'] ? 201 : 200);
            },
        );
    }

    /**
     * Cancel an unconfirmed cash payment.
     */
    public function destroy(string $reference, string $paymentReference, LookupApplicationStatusRequest $request, CancelCashClaim $action): OwnPaymentResource
    {
        $application = $this->find($reference, $request);
        $payment = Payment::query()->where('application_id', $application->id)
            ->where('reference', strtoupper(trim($paymentReference)))->firstOrFail();

        return new OwnPaymentResource($action->handle($payment, null, $request->ip(), $request->userAgent())->load(['application', 'promoCode']));
    }

    private function find(string $reference, LookupApplicationStatusRequest $request): Application
    {
        return $this->lookup->handle($reference, $request->applicantEmail(), $request->statusToken());
    }
}
