<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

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
}
