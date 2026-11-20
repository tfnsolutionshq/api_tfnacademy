<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\KidsRegistrationStatus;
use App\Models\KidsProgramme;
use App\Models\KidsRegistration;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KidsRegistration>
 */
class KidsRegistrationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'KID-'.fake()->unique()->numerify('#####'),
            'status' => KidsRegistrationStatus::New,
            'kids_programme_id' => KidsProgramme::factory(),
            'parent_name' => fake()->firstName().' '.fake()->lastName(),
            'child_first_name' => fake()->firstName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+23480'.fake()->numerify('########'),
            'age_group' => 'Kids (7 to 12)',
            'consent_at' => now('UTC'),
            'consent_version' => 'v1',
            'consent_ip' => '127.0.0.1',
            'assigned_to' => null,
            'notes' => null,
        ];
    }
}
