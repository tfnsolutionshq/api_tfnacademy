<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CareerRoleStatus;
use App\Models\CareerRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CareerRole>
 */
class CareerRoleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'r'.fake()->unique()->numberBetween(100, 9999),
            'title' => fake()->jobTitle(),
            'department' => fake()->randomElement(['Teaching', 'Operations', 'Hub', 'Marketing', 'Community']),
            'employment_type' => fake()->randomElement(['Full-time', 'Part-time', 'Volunteer']),
            'location' => 'Awka, in person and hybrid',
            'summary' => fake()->sentence(15),
            'responsibilities' => [fake()->sentence(8), fake()->sentence(8)],
            'requirements' => [fake()->sentence(8), fake()->sentence(8)],
            'status' => CareerRoleStatus::Open,
            'sort_order' => 0,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => CareerRoleStatus::Closed,
        ]);
    }
}
