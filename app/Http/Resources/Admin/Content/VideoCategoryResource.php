<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Http\Resources\Admin\AdminResource;
use App\Models\VideoCategory;
use Illuminate\Http\Request;

/**
 * @mixin VideoCategory
 */
class VideoCategoryResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sort_order' => $this->sort_order,
            'videos_count' => (int) $this->resource->getAttribute('videos_count'),
        ];
    }
}
