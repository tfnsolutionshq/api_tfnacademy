<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\HubPrice;
use App\Models\HubSpace;
use Illuminate\Http\Request;

/**
 * @mixin HubSpace
 */
class HubSpaceResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'capacity' => $this->capacity,
            'price_per_seat' => $this->price_per_seat,
            'features' => $this->features ?? [],
            'is_active' => $this->is_active,
            'rates' => $this->prices->mapWithKeys(fn (HubPrice $price): array => [
                $price->plan->value => $this->money('price', $price->price_kobo, $price->currency),
            ])->all(),
        ];
    }
}
