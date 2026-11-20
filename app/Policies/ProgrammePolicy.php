<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Programme;
use App\Models\User;

class ProgrammePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('programmes.view-any');
    }

    public function view(User $user, Programme $programme): bool
    {
        return $user->can('programmes.view');
    }

    public function create(User $user): bool
    {
        return $user->can('programmes.create');
    }

    public function update(User $user, Programme $programme): bool
    {
        return $user->can('programmes.update');
    }

    public function delete(User $user, Programme $programme): bool
    {
        return $user->can('programmes.delete');
    }

    public function publish(User $user, Programme $programme): bool
    {
        return $user->can('programmes.publish');
    }
}
