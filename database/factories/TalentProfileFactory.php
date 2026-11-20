<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TalentAvailability;
use App\Models\Programme;
use App\Models\TalentProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TalentProfile>
 */
class TalentProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 't'.fake()->unique()->numberBetween(100, 9999),
            'programme_id' => Programme::factory(),
            'name' => fake()->firstName().' '.fake()->lastName(),
            'role_title' => fake()->jobTitle(),
            'skills' => ['PHP', 'Laravel', 'SQL'],
            'availability' => TalentAvailability::OpenToFullTime,
            'bio' => fake()->sentence(14),
            'signature_project' => fake()->sentence(10),
            'photo_path' => null,
            'consent_given_at' => CarbonImmutable::now('UTC'),
            'is_published' => true,
            'sort_order' => 0,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn (): array => [
            'is_published' => false,
        ]);
    }

    public function withoutConsent(): static
    {
        return $this->state(fn (): array => [
            'consent_given_at' => null,
        ]);
    }
}
