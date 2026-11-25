<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Models\Programme;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListProgrammes
{
    /**
     * @return Builder<Programme>
     */
    public function query(): Builder
    {
        return Programme::query()->with('category')->withCount('cohorts');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'slug', 'tagline'],
            filters: [
                'status' => Filter::in('status'),
                'category_id' => Filter::exact('category_id'),
                'is_featured' => Filter::boolean('is_featured'),
                'is_kids' => Filter::boolean('is_kids'),
            ],
            sorts: [
                'name' => 'name',
                'sort_order' => 'sort_order',
                'status' => 'status',
                'version' => 'version',
                'created_at' => 'created_at',
                'updated_at' => 'updated_at',
            ],
            defaultSort: 'sort_order',
        );
    }
}
