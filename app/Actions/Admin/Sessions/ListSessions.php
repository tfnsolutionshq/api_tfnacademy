<?php

declare(strict_types=1);

namespace App\Actions\Admin\Sessions;

use App\Models\ClassSession;
use App\Models\Cohort;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListSessions
{
    /**
     * @return Builder<ClassSession>
     */
    public function query(Cohort $cohort): Builder
    {
        return ClassSession::query()->where('cohort_id', $cohort->getKey());
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['title', 'location'],
            filters: [
                'mode' => Filter::in('mode'),
                'from' => Filter::from('starts_at'),
                'to' => Filter::to('starts_at'),
            ],
            sorts: ['starts_at' => 'starts_at', 'title' => 'title', 'created_at' => 'created_at'],
            defaultSort: 'starts_at',
        );
    }
}
