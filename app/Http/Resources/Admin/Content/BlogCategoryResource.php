<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Http\Resources\Admin\AdminResource;
use App\Models\BlogCategory;
use Illuminate\Http\Request;

/**
 * @mixin BlogCategory
 */
class BlogCategoryResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'sort_order' => $this->sort_order,
            'posts_count' => (int) $this->resource->getAttribute('posts_count'),
        ];
    }
}
