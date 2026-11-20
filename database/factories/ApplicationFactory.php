<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\StartingPoint;
use App\Enums\TrainingEnvironment;
use App\Models\Application;
use App\Models\Programme;
use App\Models\Scholarship;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $phone = '+23480'.fake()->numerify('########');

        return [
            'reference' => 'TFN-'.fake()->unique()->numerify('#####'),
            'type' => ApplicationType::Paid,
            'status' => ApplicationStatus::Submitted,
            'programme_id' => Programme::factory(),
            'cohort_id' => null,
            'scholarship_id' => null,
            'starting_point' => StartingPoint::Beginner,
            'name' => fake()->firstName().' '.fake()->lastName(),
            'gender' => 'Female',
            'dob' => now()->subYears(22)->toDateString(),
            'guardian_name' => null,
            'guardian_phone' => null,
            'email' => fake()->unique()->safeEmail(),
            'phone' => $phone,
            'whatsapp' => $phone,
            'state' => 'Anambra',
            'address' => '12 Aroma Junction, Awka',
            'education_level' => 'University graduate',
            'current_status' => 'Working full-time',
            'heard_about' => 'Instagram',
            'environment' => TrainingEnvironment::InPerson,
            'consent_at' => now('UTC'),
            'consent_version' => 'v1',
            'consent_ip' => '127.0.0.1',
            'status_token_hash' => Application::hashStatusToken(Str::random(32)),
            'submitted_at' => now('UTC'),
        ];
    }

    public function scholarship(?Scholarship $scholarship = null): static
    {
        return $this->state(fn (): array => [
            'reference' => 'SCH-'.fake()->unique()->numerify('#####'),
            'type' => ApplicationType::Scholarship,
            'scholarship_id' => $scholarship !== null ? $scholarship->id : Scholarship::factory(),
        ]);
    }

    public function minor(): static
    {
        return $this->state(fn (): array => [
            'dob' => now('UTC')->subYears(15)->toDateString(),
            'guardian_name' => 'Chinedu Okafor',
            'guardian_phone' => '+2348031234567',
        ]);
    }
}
