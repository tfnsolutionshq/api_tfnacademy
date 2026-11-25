<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Staff account permissions. Model-level rule: only a super-admin may act on a super-admin account.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view-any');
    }

    public function view(User $user, User $target): bool
    {
        return $user->can('users.view');
    }

    public function create(User $user): bool
    {
        return $user->can('users.create');
    }

    public function update(User $user, User $target): bool
    {
        return $user->can('users.update') && $this->mayTouch($user, $target);
    }

    public function delete(User $user, User $target): bool
    {
        return $user->can('users.delete') && $this->mayTouch($user, $target);
    }

    public function assignRoles(User $user, User $target): bool
    {
        return $user->can('users.assign-roles') && $this->mayTouch($user, $target);
    }

    private function mayTouch(User $user, User $target): bool
    {
        return ! $target->hasRole('super-admin') || $user->hasRole('super-admin');
    }
}
