<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Models\Certification;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListCertifications
{
    /**
     * @return Builder<Certification>
     */
    public function query(): Builder
    {
        return Certification::query()->withCount('programmes');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name'],
            filters: ['name' => Filter::exact('name')],
            sorts: ['name' => 'name', 'created_at' => 'created_at'],
            defaultSort: 'name',
        );
    }
}
