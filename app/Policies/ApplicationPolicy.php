<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('applications.view-any');
    }

    public function view(User $user, Application $application): bool
    {
        return $user->can('applications.view');
    }

    public function update(User $user, Application $application): bool
    {
        return $user->can('applications.update');
    }

    public function changeStatus(User $user, Application $application): bool
    {
        return $user->can('applications.change-status');
    }

    public function export(User $user): bool
    {
        return $user->can('applications.export');
    }

    public function delete(User $user, Application $application): bool
    {
        return $user->can('applications.delete');
    }

    public function viewAnyScholarships(User $user): bool
    {
        return $user->can('scholarship-applications.view-any');
    }

    public function viewScholarship(User $user, Application $application): bool
    {
        return $user->can('scholarship-applications.view');
    }

    public function reviewScholarship(User $user, Application $application): bool
    {
        return $user->can('scholarship-applications.review');
    }

    public function decideScholarship(User $user, Application $application): bool
    {
        return $user->can('scholarship-applications.decide');
    }

    public function exportScholarships(User $user): bool
    {
        return $user->can('scholarship-applications.export');
    }
}
