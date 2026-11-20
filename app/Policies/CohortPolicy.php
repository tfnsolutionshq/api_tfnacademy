<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Cohort;
use App\Models\User;

class CohortPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cohorts.view-any');
    }

    public function view(User $user, Cohort $cohort): bool
    {
        return $user->can('cohorts.view');
    }

    public function create(User $user): bool
    {
        return $user->can('cohorts.create');
    }

    public function update(User $user, Cohort $cohort): bool
    {
        return $user->can('cohorts.update');
    }

    public function delete(User $user, Cohort $cohort): bool
    {
        return $user->can('cohorts.delete');
    }

    public function manageSeats(User $user, Cohort $cohort): bool
    {
        return $user->can('cohorts.manage-seats');
    }
}
