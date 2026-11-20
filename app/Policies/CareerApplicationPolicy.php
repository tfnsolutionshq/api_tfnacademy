<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CareerApplication;
use App\Models\User;

class CareerApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('career-applications.view-any');
    }

    public function view(User $user, CareerApplication $application): bool
    {
        return $user->can('career-applications.view');
    }

    public function update(User $user, CareerApplication $application): bool
    {
        return $user->can('career-applications.update');
    }

    public function export(User $user): bool
    {
        return $user->can('career-applications.export');
    }
}
