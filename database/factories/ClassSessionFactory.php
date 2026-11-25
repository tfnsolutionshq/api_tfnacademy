<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SessionMode;
use App\Models\ClassSession;
use App\Models\Cohort;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassSession>
 */
class ClassSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cohort_id' => Cohort::factory(),
            'title' => 'Session '.fake()->numberBetween(1, 30),
            'starts_at' => now('UTC')->addDay()->startOfHour(),
            'ends_at' => now('UTC')->addDay()->startOfHour()->addHours(2),
            'mode' => SessionMode::InPerson,
            'location' => 'Room 1',
            'link' => null,
        ];
    }

    public function past(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now('UTC')->subDay(),
            'ends_at' => now('UTC')->subDay()->addHours(2),
        ]);
    }
}
