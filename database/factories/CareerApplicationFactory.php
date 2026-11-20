<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CareerApplicationStatus;
use App\Models\CareerApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CareerApplication>
 */
class CareerApplicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'CAR-'.fake()->unique()->numerify('#####'),
            'status' => CareerApplicationStatus::New,
            'role_code' => 'general',
            'name' => fake()->firstName().' '.fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+2348031234567',
            'link' => 'https://example.com/portfolio',
            'cv_path' => null,
            'message' => fake()->paragraph(),
            'consent_at' => null,
            'consent_version' => null,
            'consent_ip' => null,
            'assigned_to' => null,
            'notes' => null,
        ];
    }
}
