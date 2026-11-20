<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\LevelModule;
use App\Models\ProgrammeLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LevelModule>
 */
class LevelModuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_level_id' => ProgrammeLevel::factory(),
            'sort_order' => fake()->numberBetween(1, 10),
            'name' => ucwords(fake()->words(4, true)),
            'description' => fake()->sentence(12),
            'is_capstone' => false,
            'is_certification_prep' => false,
        ];
    }

    public function capstone(): static
    {
        return $this->state(fn (): array => ['is_capstone' => true]);
    }
}
