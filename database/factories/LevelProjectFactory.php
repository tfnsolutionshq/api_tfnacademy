<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\LevelProject;
use App\Models\ProgrammeLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LevelProject>
 */
class LevelProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_level_id' => ProgrammeLevel::factory(),
            'sort_order' => fake()->numberBetween(1, 5),
            'label' => 'Project '.fake()->numberBetween(1, 4),
            'description' => fake()->sentence(10),
            'is_capstone' => false,
        ];
    }

    public function capstone(): static
    {
        return $this->state(fn (): array => [
            'label' => 'Capstone',
            'is_capstone' => true,
        ]);
    }
}
