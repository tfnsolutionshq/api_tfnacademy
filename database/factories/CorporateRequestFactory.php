<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CorporateDeliveryPreference;
use App\Enums\CorporateRequestStatus;
use App\Models\CorporateRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CorporateRequest>
 */
class CorporateRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'CRP-'.fake()->unique()->numerify('#####'),
            'status' => CorporateRequestStatus::New,
            'organisation' => fake()->company(),
            'industry' => 'Financial Services',
            'team_size' => '20-50',
            'training_areas' => ['Digital Skills Training'],
            'delivery_preference' => CorporateDeliveryPreference::OnSite,
            'contact_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+2348031234567',
            'message' => fake()->paragraph(),
            'consent_at' => null,
            'consent_version' => null,
            'consent_ip' => null,
            'assigned_to' => null,
            'notes' => null,
        ];
    }
}
