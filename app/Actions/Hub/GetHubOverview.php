<?php

declare(strict_types=1);

namespace App\Actions\Hub;

use App\Models\HubAmenity;
use App\Models\HubPlanConfig;
use App\Models\HubSpace;
use App\Models\Setting;
use App\Support\HubHours;
use Illuminate\Database\Eloquent\Collection;

/**
 * Retrieves the public TFN Hub overview: address, closing time, plans, active spaces with prices, and amenities.
 */
final class GetHubOverview
{
    /**
     * @return array{
     *   address: string,
     *   opening_time: string,
     *   closing_time: string,
     *   currency: string,
     *   plans: Collection<int, HubPlanConfig>,
     *   spaces: Collection<int, HubSpace>,
     *   amenities: Collection<int, HubAmenity>
     * }
     */
    public function handle(): array
    {
        $plans = HubPlanConfig::query()
            ->active()
            ->orderBy('sort_order')
            ->get();

        $spaces = HubSpace::query()
            ->active()
            ->with(['prices'])
            ->orderBy('sort_order')
            ->get();

        $amenities = HubAmenity::query()
            ->active()
            ->orderBy('sort_order')
            ->get();

        return [
            'address' => Setting::hubAddress(),
            ...HubHours::current(),
            'currency' => Setting::currency(),
            'plans' => $plans,
            'spaces' => $spaces,
            'amenities' => $amenities,
        ];
    }
}
