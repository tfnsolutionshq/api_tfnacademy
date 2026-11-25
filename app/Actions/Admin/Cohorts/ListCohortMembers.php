<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Models\Cohort;
use App\Models\Enrolment;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListCohortMembers
{
    /**
     * @return Builder<Enrolment>
     */
    public function query(Cohort $cohort): Builder
    {
        return Enrolment::query()->where('cohort_id', $cohort->getKey())->with('application');
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: [
                static function (Builder $query, string $term): void {
                    $query->whereHas('application', static function (Builder $application) use ($term): void {
                        $application->where(static function (Builder $inner) use ($term): void {
                            foreach (['name', 'email', 'phone', 'reference'] as $column) {
                                $inner->orWhere($column, 'like', "%{$term}%");
                            }
                        });
                    });
                },
            ],
            filters: ['status' => Filter::in('status')],
            sorts: ['status' => 'status', 'created_at' => 'created_at', 'activated_at' => 'activated_at'],
        );
    }
}
