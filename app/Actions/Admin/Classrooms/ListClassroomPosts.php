<?php

declare(strict_types=1);

namespace App\Actions\Admin\Classrooms;

use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListClassroomPosts
{
    /**
     * Everything in the cohort's classroom, removed posts included.
     *
     * @return Builder<ClassroomPost>
     */
    public function query(Cohort $cohort, User $actor): Builder
    {
        return ClassroomPost::query()
            ->where('cohort_id', $cohort->id)
            ->with(['author', 'attachment'])
            ->withCount(['replies', 'likes'])
            ->withExists([
                'likes as liked_by_me' => static fn (Builder $q): Builder => $q->where('user_id', $actor->id),
            ]);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['body'],
            filters: [
                'type' => Filter::in('type'),
                'parent_id' => Filter::exact('parent_id'),
                'replies' => self::flag('parent_id'),
                'pinned' => self::flag('pinned_at'),
                'removed' => self::flag('removed_at'),
            ],
            sorts: ['created_at' => 'created_at', 'pinned_at' => 'pinned_at'],
            // Pinned posts first, then newest.
            defaultSort: '-pinned_at,-created_at',
        );
    }

    private static function flag(string $column): Filter
    {
        return Filter::custom(
            static fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                ? $query->whereNotNull($column)
                : $query->whereNull($column),
            Filter::BOOLEAN_RULES,
        );
    }
}
