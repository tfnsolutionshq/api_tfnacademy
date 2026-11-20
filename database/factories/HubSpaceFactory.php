<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\HubSpace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HubSpace>
 */
class HubSpaceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'name' => fake()->words(3, true),
            'capacity' => 10,
            'description' => fake()->sentence(),
            'features' => ['Reliable power and Wi-Fi', 'Air-conditioned'],
            'price_per_seat' => false,
            'icon' => 'door-closed',
            'badge' => null,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(1, 20),
        ];
    }

    public function perSeat(int $capacity = 12): static
    {
        return $this->state(fn (): array => [
            'capacity' => $capacity,
            'price_per_seat' => true,
            'icon' => 'laptop',
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
