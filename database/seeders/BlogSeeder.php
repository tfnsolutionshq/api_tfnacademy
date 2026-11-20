<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BlogPostStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Support\ReadTimeCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Idempotently seeds blog categories and sample articles from docs/specs/blog.json (OD-05).
 */
class BlogSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/blog.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{
         *     categories: list<array{name: string, sort_order: int}>,
         *     articles: list<array<string, mixed>>
         * } $spec
         */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $categoriesByName = [];

        foreach ($spec['categories'] as $catData) {
            $name = (string) $catData['name'];
            $category = BlogCategory::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'sort_order' => (int) $catData['sort_order'],
                ],
            );

            $categoriesByName[$name] = $category;
        }

        $baseTime = CarbonImmutable::now('UTC');

        foreach ($spec['articles'] as $index => $articleData) {
            $categoryName = (string) $articleData['category'];
            $category = $categoriesByName[$categoryName]
                ?? throw new RuntimeException("Unknown blog category [{$categoryName}] in blog.json.");

            /** @var list<array<string, mixed>> $body */
            $body = (array) $articleData['body'];
            $label = isset($articleData['read_time_label']) && is_string($articleData['read_time_label'])
                ? $articleData['read_time_label']
                : null;
            $readTime = ReadTimeCalculator::parseLabel($label)
                ?? ReadTimeCalculator::minutesFromBody($body);

            $status = BlogPostStatus::from((string) ($articleData['status'] ?? BlogPostStatus::Published->value));

            BlogPost::query()->firstOrCreate(
                ['slug' => (string) $articleData['slug']],
                [
                    'title' => (string) $articleData['title'],
                    'excerpt' => (string) $articleData['excerpt'],
                    'category_id' => $category->id,
                    'body' => $body,
                    'cover_path' => null,
                    'cover_icon' => isset($articleData['cover_icon']) ? (string) $articleData['cover_icon'] : null,
                    'status' => $status,
                    'published_at' => $status === BlogPostStatus::Published ? $baseTime->subHours($index) : null,
                    'author_name' => (string) ($articleData['author_name'] ?? 'TFN Academy Editorial'),
                    'read_time' => $readTime,
                ],
            );
        }
    }
}
