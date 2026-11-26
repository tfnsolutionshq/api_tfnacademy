<?php

declare(strict_types=1);

namespace App\Actions\Videos;

use App\Models\Video;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Published videos, optionally narrowed to a category.
 */
final class ListPublicVideos
{
    /**
     * @return LengthAwarePaginator<int, Video>
     */
    public function handle(?string $category = null, int $page = 1, int $perPage = 15): LengthAwarePaginator
    {
        $query = Video::query()
            ->published()
            ->orderBy('sort_order')
            ->orderByDesc('published_at')
            ->orderBy('id');

        if ($category !== null) {
            $query->where('category', $category);
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }
}
