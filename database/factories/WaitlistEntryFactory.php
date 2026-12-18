<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StartingPoint;
use App\Enums\TrainingEnvironment;
use App\Models\Programme;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaitlistEntry>
 */
class WaitlistEntryFactory extends Factory
{
    protected $model = WaitlistEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_id' => Programme::factory(),
            'starting_point' => StartingPoint::Beginner,
            'name' => fake()->firstName().' '.fake()->lastName(),
            'gender' => 'Female',
            'dob' => '2000-01-15',
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+2348031234567',
            'whatsapp' => '+2348031234567',
            'state' => 'Lagos',
            'environment' => TrainingEnvironment::InPerson,
            'consent_at' => now(),
            'consent_version' => 'v1',
        ];
    }
}
