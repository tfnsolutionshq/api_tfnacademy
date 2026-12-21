<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Models\AssignmentSubmission;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListSubmissions
{
    /**
     * @return Builder<AssignmentSubmission>
     */
    public function query(): Builder
    {
        return AssignmentSubmission::query()->with(['item.module', 'enrolment.user', 'enrolment.cohort']);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: [
                static fn (Builder $query, string $term) => $query->whereHas('enrolment.user', static fn (Builder $user) => $user
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")),
                static fn (Builder $query, string $term) => $query->whereHas('item', static fn (Builder $item) => $item->where('title', 'like', "%{$term}%")),
            ],
            filters: [
                'status' => Filter::in('status'),
                'item_id' => Filter::exact('module_item_id'),
                'cohort_id' => Filter::custom(
                    static fn (Builder $query, mixed $value) => $query->whereHas('enrolment', static fn (Builder $enrolment) => $enrolment->where('cohort_id', (string) $value)),
                    ['uuid'],
                ),
                'is_late' => Filter::boolean('is_late'),
                'submitted_from' => Filter::from('submitted_at'),
                'submitted_to' => Filter::to('submitted_at'),
            ],
            sorts: ['submitted_at' => 'submitted_at', 'score' => 'score', 'created_at' => 'created_at'],
            defaultSort: '-submitted_at',
        );
    }
}
