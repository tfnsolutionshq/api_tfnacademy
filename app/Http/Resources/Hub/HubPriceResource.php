<?php

declare(strict_types=1);

namespace App\Http\Resources\Hub;

use App\Models\HubPrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HubPrice
 */
class HubPriceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $money = $this->money();

        return [
            'plan' => $this->plan->value,
            'label' => $this->plan->label(),
            'unit' => $this->plan->unit(),
            'price_kobo' => $money->kobo(),
            'price' => $money->format(),
            'currency' => $money->currency(),
        ];
    }
}
