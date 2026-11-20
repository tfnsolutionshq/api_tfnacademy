<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ConsultationStatus;
use App\Models\ConsultationRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsultationRequest>
 */
class ConsultationRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'CON-'.fake()->unique()->numerify('#####'),
            'status' => ConsultationStatus::New,
            'name' => fake()->name(),
            'company' => fake()->company(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+2348031234567',
            'need' => 'Not sure yet',
            'engagement_type' => 'Full-time hire',
            'budget_range' => 'NGN 100,000 to 300,000',
            'message' => fake()->paragraph(),
            'talent_id' => null,
            'talent_code' => null,
            'consent_at' => null,
            'consent_version' => null,
            'consent_ip' => null,
            'assigned_to' => null,
            'notes' => null,
        ];
    }
}
