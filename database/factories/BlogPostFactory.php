<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BlogPostStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BlogPost>
 */
class BlogPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(6);

        return [
            'slug' => Str::slug($title),
            'title' => $title,
            'excerpt' => fake()->sentence(18),
            'category_id' => BlogCategory::factory(),
            'body' => [
                ['type' => 'paragraph', 'text' => fake()->paragraph(4)],
                ['type' => 'heading', 'text' => fake()->sentence(4)],
                ['type' => 'list', 'items' => [fake()->sentence(6), fake()->sentence(6)]],
            ],
            'cover_path' => null,
            'cover_icon' => 'book-open',
            'status' => BlogPostStatus::Published,
            'published_at' => CarbonImmutable::now('UTC')->subDay(),
            'author_name' => 'TFN Academy Editorial',
            'read_time' => 3,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => [
            'status' => BlogPostStatus::Draft,
            'published_at' => null,
        ]);
    }

    public function scheduled(?CarbonImmutable $publishAt = null): static
    {
        return $this->state(fn (): array => [
            'status' => BlogPostStatus::Scheduled,
            'published_at' => $publishAt ?? CarbonImmutable::now('UTC')->addDay(),
        ]);
    }
}
