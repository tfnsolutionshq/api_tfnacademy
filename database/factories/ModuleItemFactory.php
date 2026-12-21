<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ItemType;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModuleItem>
 */
class ModuleItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'level_module_id' => LevelModule::factory(),
            'type' => ItemType::Video,
            'title' => ucfirst(fake()->words(3, true)),
            'sort_order' => 1,
            'duration_minutes' => 10,
            'is_published' => true,
            'external_url' => 'https://videos.example.com/watch/'.fake()->numberBetween(1000, 9999),
        ];
    }

    public function document(): static
    {
        return $this->state(fn (): array => ['type' => ItemType::Document, 'external_url' => null]);
    }

    public function assignment(?int $maxScore = 100): static
    {
        return $this->state(fn (): array => [
            'type' => ItemType::Assignment,
            'external_url' => null,
            'instructions' => 'Build the thing and send us a link.',
            'max_score' => $maxScore,
            'due_at' => now()->addWeek(),
        ]);
    }

    public function quiz(): static
    {
        return $this->state(fn (): array => [
            'type' => ItemType::Quiz,
            'external_url' => null,
            'time_limit_minutes' => 30,
            'pass_percent' => 70,
            'max_attempts' => 3,
            'allow_review' => false,
        ]);
    }

    public function liveClass(): static
    {
        return $this->state(fn (): array => ['type' => ItemType::LiveClass, 'external_url' => null]);
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['is_published' => false]);
    }
}
