<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Scholarship;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Scholarship>
 */
class ScholarshipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucwords(fake()->unique()->words(3, true)).' Grant';

        return [
            'code' => Str::slug($name).'-'.fake()->unique()->numberBetween(10, 999),
            'name' => $name,
            'percent' => 50,
            'icon' => 'award',
            'badge' => null,
            'description' => fake()->paragraph(),
            'requirements' => ['Letter of motivation', 'Interview'],
            'applicant_prompt' => fake()->sentence(),
            'requires_financial_circumstances' => false,
            'eligibility_rule' => null,
            'sort_order' => fake()->numberBetween(1, 50),
            'is_draft_addition' => false,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
