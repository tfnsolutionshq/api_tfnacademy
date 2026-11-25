<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Models\HubSpace;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListHubAdminSpaces
{
    /**
     * @return Builder<HubSpace>
     */
    public function query(): Builder
    {
        return HubSpace::query()->with('prices');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'slug'],
            filters: ['is_active' => Filter::boolean('is_active')],
            sorts: ['sort_order' => 'sort_order', 'name' => 'name', 'capacity' => 'capacity'],
            defaultSort: 'sort_order',
        );
    }
}
