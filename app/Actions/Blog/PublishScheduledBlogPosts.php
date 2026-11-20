<?php

declare(strict_types=1);

namespace App\Actions\Blog;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Transitions scheduled blog posts whose published_at timestamp has arrived to published.
 */
final class PublishScheduledBlogPosts
{
    public function handle(?CarbonImmutable $now = null): int
    {
        $cutoff = $now ?? CarbonImmutable::now('UTC');
        $publishedCount = 0;

        BlogPost::query()
            ->where('status', BlogPostStatus::Scheduled->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $cutoff)
            ->chunkById(100, function ($posts) use (&$publishedCount): void {
                DB::transaction(function () use ($posts, &$publishedCount): void {
                    foreach ($posts as $post) {
                        $post->update(['status' => BlogPostStatus::Published]);
                        $publishedCount++;
                    }
                });
            });

        return $publishedCount;
    }
}
