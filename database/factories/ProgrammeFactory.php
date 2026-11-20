<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Programme;
use App\Models\ProgrammeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Programme>
 */
class ProgrammeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucwords(fake()->unique()->words(3, true));

        return [
            'category_id' => ProgrammeCategory::factory(),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(10, 999),
            'name' => $name,
            'short_name' => $name,
            'icon' => 'code',
            'tagline' => fake()->sentence(8),
            'tags' => ['Tech', 'Career', 'Hands-on'],
            'tools_text' => 'VS Code, Git, Chrome DevTools.',
            'need_to_know' => fake()->paragraph(),
            'able_to_do' => fake()->paragraph(),
            'real_world_problem' => fake()->paragraph(),
            'proof_project' => fake()->paragraph(),
            'career_translation' => fake()->paragraph(),
            'sort_order' => fake()->numberBetween(1, 50),
            'is_featured' => false,
            'is_published' => true,
            'published_at' => now(),
        ];
    }

    public function featured(): static
    {
        return $this->state(fn (): array => ['is_featured' => true]);
    }

    public function unpublished(): static
    {
        return $this->state(fn (): array => [
            'is_published' => false,
            'published_at' => null,
        ]);
    }
}
