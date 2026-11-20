<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *     post: BlogPost,
 *     related_posts: Collection<int, BlogPost>,
 * } $resource
 */
class BlogPostDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BlogPost $post */
        $post = $this->resource['post'];
        /** @var Collection<int, BlogPost> $relatedPosts */
        $relatedPosts = $this->resource['related_posts'];

        return [
            'id' => $post->id,
            'slug' => $post->slug,
            'title' => $post->title,
            'excerpt' => $post->excerpt,
            'category' => $post->category !== null ? [
                'slug' => $post->category->slug,
                'name' => $post->category->name,
            ] : null,
            'body' => $post->body,
            'cover_url' => $post->coverUrl(),
            'cover_icon' => $post->cover_icon,
            'author_name' => $post->author_name,
            'read_time' => $post->read_time,
            'read_time_label' => $post->readTimeLabel(),
            'published_at' => $post->published_at?->toIso8601String(),
            'related_posts' => BlogPostCardResource::collection($relatedPosts),
        ];
    }
}
