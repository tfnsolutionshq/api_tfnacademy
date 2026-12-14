<?php

declare(strict_types=1);

namespace App\Actions\Videos;

use App\Models\Video;
use App\Models\VideoCategory;
use Illuminate\Database\Eloquent\Collection;

/**
 * Categories that have at least one published video, so the site never shows an empty filter.
 */
final class ListPublicVideoCategories
{
    /**
     * @return Collection<int, VideoCategory>
     */
    public function handle(): Collection
    {
        $published = Video::query()->published()->whereColumn('videos.category', 'video_categories.name');

        return VideoCategory::query()
            ->addSelect(['videos_count' => (clone $published)->selectRaw('count(*)')])
            ->whereExists((clone $published)->toBase())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }
}
