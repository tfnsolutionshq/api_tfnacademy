<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Actions\Payments\ValidatePromoCode;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Payments\ValidatePromoCodeRequest;
use App\Http\Resources\Payments\PromoCodeValidationResource;
use Illuminate\Http\JsonResponse;

class PromoCodeController extends ApiController
{
    /**
     * Validate a discount promo code for an application and return computed totals.
     *
     * Public endpoint (no permission required). Rate limited to 10 requests/min per IP.
     */
    public function validateCode(
        ValidatePromoCodeRequest $request,
        ValidatePromoCode $action,
    ): JsonResponse {
        $result = $action->handle(
            code: (string) $request->validated('code'),
            applicationReference: (string) $request->validated('application_reference'),
        );

        return $this->ok(new PromoCodeValidationResource($result));
    }
}
