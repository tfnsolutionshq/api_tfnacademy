<?php

declare(strict_types=1);

namespace App\Http\Resources\Hub;

use App\Enums\HubPlan;
use App\Models\HubPrice;
use App\Models\HubSpace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HubSpace
 */
class HubSpaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $planOrder = array_flip(array_map(
            static fn (HubPlan $plan): string => $plan->value,
            HubPlan::cases(),
        ));

        $orderedPrices = $this->prices
            ->sortBy(static fn (HubPrice $price): int => $planOrder[$price->plan->value])
            ->values();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'capacity' => $this->capacity,
            'badge' => $this->badge,
            'description' => $this->description,
            'features' => $this->features ?? [],
            'icon' => $this->icon,
            'price_per_seat' => (bool) $this->price_per_seat,
            'is_exclusive' => $this->isExclusive(),
            'sort_order' => $this->sort_order,
            'prices' => HubPriceResource::collection($orderedPrices)->resolve($request),
        ];
    }
}
