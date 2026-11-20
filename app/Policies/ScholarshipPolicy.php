<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Scholarship;
use App\Models\User;

class ScholarshipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('scholarships.view-any');
    }

    public function view(User $user, Scholarship $scholarship): bool
    {
        return $user->can('scholarships.view');
    }

    public function create(User $user): bool
    {
        return $user->can('scholarships.create');
    }

    public function update(User $user, Scholarship $scholarship): bool
    {
        return $user->can('scholarships.update');
    }

    public function delete(User $user, Scholarship $scholarship): bool
    {
        return $user->can('scholarships.delete');
    }
}
