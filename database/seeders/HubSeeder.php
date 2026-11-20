<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\HubPlan;
use App\Models\HubAmenity;
use App\Models\HubPlanConfig;
use App\Models\HubPrice;
use App\Models\HubSpace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Idempotently seeds TFN Hub plans, spaces, placeholder kobo prices, and amenities from docs/specs/hub.json.
 */
class HubSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/hub.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /**
         * @var array{
         *   plans: list<array{
         *     code: string,
         *     label: string,
         *     unit: string,
         *     description: string,
         *     max_units: int
         *   }>,
         *   spaces: list<array{
         *     slug: string,
         *     name: string,
         *     capacity: int,
         *     badge: string|null,
         *     description: string,
         *     features: list<string>,
         *     icon: string,
         *     price_per_seat: bool,
         *     sort_order: int,
         *     prices_kobo: array<string, int>
         *   }>,
         *   amenities: list<array{
         *     icon: string,
         *     title: string,
         *     description: string,
         *     sort_order: int
         *   }>
         * } $spec
         */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($spec['plans'] as $index => $planData) {
            $plan = HubPlan::from($planData['code']);

            HubPlanConfig::query()->firstOrCreate(
                ['code' => $plan->value],
                [
                    'label' => $planData['label'],
                    'unit' => $planData['unit'],
                    'description' => $planData['description'],
                    'max_units' => (int) $planData['max_units'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ],
            );
        }

        foreach ($spec['spaces'] as $spaceData) {
            $space = HubSpace::query()->firstOrCreate(
                ['slug' => $spaceData['slug']],
                [
                    'name' => $spaceData['name'],
                    'capacity' => (int) $spaceData['capacity'],
                    'badge' => $spaceData['badge'],
                    'description' => $spaceData['description'],
                    'features' => $spaceData['features'],
                    'icon' => $spaceData['icon'],
                    'price_per_seat' => (bool) $spaceData['price_per_seat'],
                    'is_active' => true,
                    'sort_order' => (int) $spaceData['sort_order'],
                ],
            );

            foreach ($spaceData['prices_kobo'] as $planCode => $priceKobo) {
                $plan = HubPlan::from($planCode);

                HubPrice::query()->firstOrCreate(
                    [
                        'space_id' => $space->id,
                        'plan' => $plan->value,
                    ],
                    [
                        'price_kobo' => (int) $priceKobo,
                        'currency' => (string) config('tfn.currency', 'NGN'),
                    ],
                );
            }
        }

        foreach ($spec['amenities'] as $amenityData) {
            $slug = Str::slug($amenityData['title']);

            HubAmenity::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'icon' => $amenityData['icon'],
                    'title' => $amenityData['title'],
                    'description' => $amenityData['description'],
                    'sort_order' => (int) $amenityData['sort_order'],
                    'is_active' => true,
                ],
            );
        }
    }
}
