<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CohortStatus;
use App\Models\Cohort;
use App\Models\Programme;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cohort>
 */
class CohortFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_id' => Programme::factory(),
            'name' => 'Cohort '.fake()->numberBetween(1, 20),
            'start_date' => null,
            'end_date' => null,
            'seats_total' => 20,
            'seats_reserved' => 0,
            'seats_taken' => 0,
            'fee_kobo' => null,
            'currency' => 'NGN',
            'whatsapp_link' => null,
            'status' => CohortStatus::Open,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => CohortStatus::Draft]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['status' => CohortStatus::Closed]);
    }
}
