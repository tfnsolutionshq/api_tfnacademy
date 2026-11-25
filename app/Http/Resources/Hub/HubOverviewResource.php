<?php

declare(strict_types=1);

namespace App\Http\Resources\Hub;

use App\Models\HubAmenity;
use App\Models\HubPlanConfig;
use App\Models\HubSpace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *   address: string,
 *   opening_time: string,
 *   closing_time: string,
 *   currency: string,
 *   plans: Collection<int, HubPlanConfig>,
 *   spaces: Collection<int, HubSpace>,
 *   amenities: Collection<int, HubAmenity>
 * } $resource
 */
class HubOverviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'address' => $this->resource['address'],
            'opening_time' => $this->resource['opening_time'],
            'closing_time' => $this->resource['closing_time'],
            'currency' => $this->resource['currency'],
            'plans' => HubPlanResource::collection($this->resource['plans'])->resolve($request),
            'spaces' => HubSpaceResource::collection($this->resource['spaces'])->resolve($request),
            'amenities' => HubAmenityResource::collection($this->resource['amenities'])->resolve($request),
        ];
    }
}
