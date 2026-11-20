<?php

declare(strict_types=1);

namespace App\Http\Resources\Settings;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array<string, mixed> $resource
 */
class PublicSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $feeKobo = (int) ($this->resource['course_fee_kobo'] ?? config('tfn.course_fee_kobo', 15_000_000));
        $currency = (string) ($this->resource['currency'] ?? config('tfn.currency', 'NGN'));
        $money = Money::fromKobo($feeKobo, $currency);

        return array_merge($this->resource, [
            'course_fee_kobo' => $money->kobo(),
            'course_fee' => $money->format(),
            'currency' => $money->currency(),
        ]);
    }
}
