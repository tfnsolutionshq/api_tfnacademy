<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\Enrolment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrolment>
 */
class EnrolmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'programme_id' => static fn (array $attributes): string => Application::query()->findOrFail($attributes['application_id'])->programme_id,
            'cohort_id' => null,
            'status' => EnrolmentStatus::Active,
        ];
    }
}
