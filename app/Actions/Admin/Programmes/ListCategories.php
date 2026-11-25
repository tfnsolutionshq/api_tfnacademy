<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Models\ProgrammeCategory;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListCategories
{
    /**
     * @return Builder<ProgrammeCategory>
     */
    public function query(): Builder
    {
        return ProgrammeCategory::query()->withCount('programmes');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'slug'],
            filters: ['slug' => Filter::exact('slug')],
            sorts: ['name' => 'name', 'sort_order' => 'sort_order'],
            defaultSort: 'sort_order',
        );
    }
}
