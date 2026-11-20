<?php

declare(strict_types=1);

namespace App\Actions\Blog;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists blog categories ordered by sort_order with published post counts.
 */
final class ListBlogCategories
{
    /**
     * @return Collection<int, BlogCategory>
     */
    public function handle(): Collection
    {
        return BlogCategory::query()
            ->withCount([
                'posts as posts_count' => function (Builder $query): void {
                    /** @var Builder<BlogPost> $query */
                    $query->published();
                },
            ])
            ->orderBy('sort_order')
            ->get();
    }
}
