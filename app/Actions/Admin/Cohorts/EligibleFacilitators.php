<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who can be assigned as a facilitator: active accounts holding the facilitator role (`instructor`).
 * This is a data eligibility rule, not an authorisation check.
 */
final class EligibleFacilitators
{
    /**
     * @return Builder<User>
     */
    public function query(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', static fn (Builder $roles): Builder => $roles->where('name', 'instructor'));
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'email'],
            filters: [
                'cohort_id' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->whereIn(
                        $query->qualifyColumn('id'),
                        DB::table('cohort_facilitators')->select('user_id')->where('cohort_id', (string) $value),
                    ),
                    ['uuid'],
                ),
            ],
            sorts: ['name' => 'name', 'email' => 'email', 'created_at' => 'created_at'],
            defaultSort: 'name',
        );
    }
}
