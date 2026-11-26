<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content;

use App\Models\BlogCategory;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListBlogCategories
{
    /**
     * @return Builder<BlogCategory>
     */
    public function query(): Builder
    {
        return BlogCategory::query()->withCount('posts');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'slug'],
            sorts: ['sort_order' => 'sort_order', 'name' => 'name', 'created_at' => 'created_at'],
            defaultSort: 'sort_order',
        );
    }
}
