<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content;

use App\Models\Video;
use App\Models\VideoCategory;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListVideoCategories
{
    /**
     * @return Builder<VideoCategory>
     */
    public function query(): Builder
    {
        return VideoCategory::query()->addSelect([
            'videos_count' => Video::query()->selectRaw('count(*)')->whereColumn('videos.category', 'video_categories.name'),
        ]);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name'],
            sorts: ['sort_order' => 'sort_order', 'name' => 'name', 'created_at' => 'created_at'],
            defaultSort: 'sort_order',
        );
    }
}
