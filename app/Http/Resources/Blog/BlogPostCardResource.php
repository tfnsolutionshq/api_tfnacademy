<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

use App\Models\BlogPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BlogPost
 */
class BlogPostCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'category' => $this->category !== null ? [
                'slug' => $this->category->slug,
                'name' => $this->category->name,
            ] : null,
            'cover_url' => $this->coverUrl(),
            'cover_icon' => $this->cover_icon,
            'author_name' => $this->author_name,
            'read_time' => $this->read_time,
            'read_time_label' => $this->readTimeLabel(),
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
