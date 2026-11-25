<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Actions\Payments\VerifyOnlinePayment;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Payments\LookupPaymentStatusRequest;
use App\Http\Resources\Payments\PaymentResource;
use Illuminate\Http\JsonResponse;

class PaymentVerificationController extends ApiController
{
    /**
     * Ask the gateway whether an online payment succeeded, and confirm it if so.
     *
     * Public endpoint (no permission required). Second-factor protected (applicant email or token) and idempotent.
     */
    public function __invoke(
        string $reference,
        LookupPaymentStatusRequest $request,
        VerifyOnlinePayment $action,
    ): JsonResponse {
        return $this->ok(new PaymentResource($action->handle(
            $reference,
            $request->applicantEmail(),
            $request->statusToken(),
        )));
    }
}
