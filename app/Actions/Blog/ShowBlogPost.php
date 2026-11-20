<?php

declare(strict_types=1);

namespace App\Actions\Blog;

use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Collection;

/**
 * Retrieves a published blog post by slug alongside up to 3 related published posts.
 */
final class ShowBlogPost
{
    /**
     * @return array{post: BlogPost, related_posts: Collection<int, BlogPost>}
     */
    public function handle(string $slug): array
    {
        $normalized = strtolower(trim($slug));

        $post = BlogPost::query()
            ->published()
            ->with('category')
            ->where('slug', $normalized)
            ->firstOrFail();

        $related = BlogPost::query()
            ->published()
            ->with('category')
            ->where('id', '!=', $post->id)
            ->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END', [$post->category_id])
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();

        return [
            'post' => $post,
            'related_posts' => $related,
        ];
    }
}
