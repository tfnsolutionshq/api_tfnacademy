<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Models\Certificate;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListCertificates
{
    /**
     * @return Builder<Certificate>
     */
    public function query(): Builder
    {
        return Certificate::query()->with('programme');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['number', 'holder_name'],
            filters: [
                'status' => Filter::in('status'),
                'programme_id' => Filter::exact('programme_id'),
                'level' => Filter::exact('level'),
                'issued_from' => Filter::from('issued_at'),
                'issued_to' => Filter::to('issued_at'),
            ],
            sorts: ['number' => 'number', 'holder_name' => 'holder_name', 'issued_at' => 'issued_at'],
            defaultSort: '-issued_at',
        );
    }
}
