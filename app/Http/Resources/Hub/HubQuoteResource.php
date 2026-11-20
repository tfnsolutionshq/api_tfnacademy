<?php

declare(strict_types=1);

namespace App\Http\Resources\Hub;

use App\Enums\HubPlan;
use App\Models\HubSpace;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *   space: HubSpace,
 *   plan: HubPlan,
 *   units: int,
 *   guests: int,
 *   seats: int,
 *   start_date: string,
 *   start_time: string,
 *   end_date: string,
 *   end_time: string,
 *   unit_price: Money,
 *   total: Money,
 *   currency: string,
 *   is_available: bool
 * } $resource
 */
class HubQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var HubSpace $space */
        $space = $this->resource['space'];
        /** @var HubPlan $plan */
        $plan = $this->resource['plan'];
        /** @var Money $unitPrice */
        $unitPrice = $this->resource['unit_price'];
        /** @var Money $total */
        $total = $this->resource['total'];

        return [
            'space' => [
                'id' => $space->id,
                'slug' => $space->slug,
                'name' => $space->name,
                'capacity' => $space->capacity,
                'price_per_seat' => (bool) $space->price_per_seat,
                'is_exclusive' => $space->isExclusive(),
            ],
            'plan' => $plan->value,
            'units' => $this->resource['units'],
            'guests' => $this->resource['guests'],
            'seats' => $this->resource['seats'],
            'start_date' => $this->resource['start_date'],
            'start_time' => $this->resource['start_time'],
            'end_date' => $this->resource['end_date'],
            'end_time' => $this->resource['end_time'],
            'unit_price_kobo' => $unitPrice->kobo(),
            'unit_price' => $unitPrice->format(),
            'total_kobo' => $total->kobo(),
            'total' => $total->format(),
            'currency' => $this->resource['currency'],
            'is_available' => $this->resource['is_available'],
        ];
    }
}
