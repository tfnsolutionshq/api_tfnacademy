<?php

declare(strict_types=1);

namespace App\Actions\Admin\Students;

use App\Enums\StudentStatus;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

final class ListStudents
{
    public const RELATIONS = ['enrolments.application', 'enrolments.programme', 'enrolments.cohort'];

    /**
     * @return Builder<User>
     */
    public function query(): Builder
    {
        return User::query()->students()->with(self::RELATIONS);
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'email', 'phone'],
            filters: [
                'status' => Filter::custom(
                    static fn (Builder $query, mixed $value): mixed => $query->scopes(['withStudentStatus' => [StudentStatus::from((string) $value)]]),
                    ['string', Rule::enum(StudentStatus::class)],
                ),
                'programme_id' => $this->enrolmentFilter('programme_id'),
                'cohort_id' => $this->enrolmentFilter('cohort_id'),
            ],
            sorts: [
                'name' => 'name',
                'email' => 'email',
                'created_at' => 'created_at',
                'last_login_at' => 'last_login_at',
            ],
            defaultSort: 'name',
        );
    }

    private function enrolmentFilter(string $column): Filter
    {
        return Filter::custom(
            static fn (Builder $query, mixed $value): Builder => $query->whereHas(
                'enrolments',
                static fn (Builder $enrolments): Builder => $enrolments->where($column, (string) $value),
            ),
            ['uuid'],
        );
    }
}
