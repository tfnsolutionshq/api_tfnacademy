<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListProgrammeVersions
{
    /**
     * @return Builder<ProgrammeVersion>
     */
    public function query(Programme $programme): Builder
    {
        return ProgrammeVersion::query()->where('programme_id', $programme->getKey());
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['snapshot'],
            filters: ['version' => Filter::exact('version')],
            sorts: ['version' => 'version', 'created_at' => 'created_at'],
            defaultSort: '-version',
        );
    }
}
