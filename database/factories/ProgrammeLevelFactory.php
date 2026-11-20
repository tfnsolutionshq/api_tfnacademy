<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProgrammeLevelKind;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProgrammeLevel>
 */
class ProgrammeLevelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_id' => Programme::factory(),
            'kind' => ProgrammeLevelKind::Beginner,
            'sort_order' => 1,
            'prerequisites' => 'Basic computer literacy.',
            'expectations' => fake()->paragraph(),
        ];
    }

    public function advanced(): static
    {
        return $this->state(fn (): array => [
            'kind' => ProgrammeLevelKind::Advanced,
            'sort_order' => 2,
        ]);
    }

    public function singleCourse(): static
    {
        return $this->state(fn (): array => [
            'kind' => ProgrammeLevelKind::SingleCourse,
            'sort_order' => 1,
        ]);
    }
}
