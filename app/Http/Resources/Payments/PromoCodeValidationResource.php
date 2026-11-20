<?php

declare(strict_types=1);

namespace App\Http\Resources\Payments;

use App\Models\PromoCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *     promo_code: PromoCode,
 *     fee_kobo: int,
 *     discount_kobo: int,
 *     total_due_kobo: int,
 *     fee: string,
 *     discount: string,
 *     total_due: string,
 *     currency: string
 * } $resource
 */
class PromoCodeValidationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PromoCode $promoCode */
        $promoCode = $this->resource['promo_code'];

        return [
            'code' => $promoCode->code,
            'type' => $promoCode->type->value,
            'value' => $promoCode->value,
            'label' => $promoCode->label,
            'fee_kobo' => $this->resource['fee_kobo'],
            'fee' => $this->resource['fee'],
            'discount_kobo' => $this->resource['discount_kobo'],
            'discount' => $this->resource['discount'],
            'total_due_kobo' => $this->resource['total_due_kobo'],
            'total_due' => $this->resource['total_due'],
            'currency' => $this->resource['currency'],
        ];
    }
}
