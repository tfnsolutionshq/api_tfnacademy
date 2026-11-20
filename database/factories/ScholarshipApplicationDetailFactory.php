<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ScholarshipDecision;
use App\Models\Application;
use App\Models\ScholarshipApplicationDetail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScholarshipApplicationDetail>
 */
class ScholarshipApplicationDetailFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'application_id' => Application::factory()->scholarship(),
            'motivation' => fake()->paragraph(3),
            'supporting_info' => fake()->sentence(10),
            'financial_circumstances' => null,
            'document_path' => null,
            'test_link_sent_at' => null,
            'test_score' => null,
            'decision' => ScholarshipDecision::Pending,
            'decided_at' => null,
            'decided_by' => null,
            'decision_note' => null,
            'decision_due_at' => now('UTC')->addWeekdays(5),
        ];
    }

    public function withFinancialCircumstances(): static
    {
        return $this->state(fn (): array => [
            'financial_circumstances' => fake()->paragraph(2),
        ]);
    }

    public function awarded(): static
    {
        return $this->state(fn (): array => [
            'decision' => ScholarshipDecision::Awarded,
            'decided_at' => now('UTC'),
        ]);
    }

    public function declined(): static
    {
        return $this->state(fn (): array => [
            'decision' => ScholarshipDecision::Declined,
            'decided_at' => now('UTC'),
        ]);
    }
}
