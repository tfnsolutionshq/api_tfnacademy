<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Models\Cohort;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListCohorts
{
    public const RELATIONS = ['programme.openCohort', 'facilitators.user'];

    /**
     * @return Builder<Cohort>
     */
    public function query(): Builder
    {
        return Cohort::query()->with(self::RELATIONS);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: [
                'name',
                'venue',
                static function (Builder $query, string $term): void {
                    $query->whereHas('programme', static fn (Builder $p): Builder => $p->where('name', 'like', "%{$term}%"));
                },
            ],
            filters: [
                'programme_id' => Filter::exact('programme_id'),
                'status' => Filter::in('status'),
                'mode' => Filter::in('mode'),
                'starts_from' => Filter::from('start_date'),
                'starts_to' => Filter::to('start_date'),
            ],
            sorts: [
                'name' => 'name',
                'start_date' => 'start_date',
                'capacity' => 'seats_total',
                'status' => 'status',
                'created_at' => 'created_at',
            ],
        );
    }
}
