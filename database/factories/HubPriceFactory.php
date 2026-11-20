<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HubPlan;
use App\Models\HubPrice;
use App\Models\HubSpace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HubPrice>
 */
class HubPriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'space_id' => HubSpace::factory(),
            'plan' => HubPlan::Daily,
            'price_kobo' => 5_000_000,
            'currency' => 'NGN',
        ];
    }
}
