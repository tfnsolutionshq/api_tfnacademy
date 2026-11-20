<?php

declare(strict_types=1);

namespace App\Actions\Blog;

use App\Models\BlogPost;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists published blog posts with optional category filter and search across title, excerpt, and category.
 */
final class ListBlogPosts
{
    /**
     * @return LengthAwarePaginator<int, BlogPost>
     */
    public function handle(
        ?string $categorySlug = null,
        ?string $search = null,
        int $page = 1,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = BlogPost::query()
            ->published()
            ->with('category')
            ->orderByDesc('published_at')
            ->orderByDesc('created_at');

        if ($categorySlug !== null && trim($categorySlug) !== '') {
            $normalizedCat = strtolower(trim($categorySlug));
            $query->whereHas('category', function (Builder $categoryQuery) use ($normalizedCat): void {
                $categoryQuery->whereRaw('LOWER(slug) = ?', [$normalizedCat])
                    ->orWhereRaw('LOWER(name) = ?', [$normalizedCat]);
            });
        }

        if ($search !== null && trim($search) !== '') {
            $normalizedSearch = mb_strtolower(trim($search));
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $normalizedSearch);
            $pattern = "%{$escaped}%";

            $query->where(function (Builder $q) use ($pattern): void {
                $q->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(excerpt) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('category', function (Builder $categoryQuery) use ($pattern): void {
                        $categoryQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(slug) LIKE ? ESCAPE '!'", [$pattern]);
                    });
            });
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }
}
