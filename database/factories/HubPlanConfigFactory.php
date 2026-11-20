<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HubPlan;
use App\Models\HubPlanConfig;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HubPlanConfig>
 */
class HubPlanConfigFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $plan = fake()->randomElement(HubPlan::cases());

        return [
            'code' => $plan,
            'label' => $plan->label(),
            'unit' => $plan->unit(),
            'description' => fake()->sentence(),
            'max_units' => $plan->defaultMaxUnits(),
            'sort_order' => 1,
            'is_active' => true,
        ];
    }
}
