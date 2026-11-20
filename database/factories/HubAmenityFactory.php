<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\HubAmenity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HubAmenity>
 */
class HubAmenityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'icon' => 'wifi',
            'title' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'sort_order' => fake()->numberBetween(1, 20),
            'is_active' => true,
        ];
    }
}
