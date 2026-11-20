<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\HubSpace;
use App\Models\User;

class HubSpacePolicy
{
    public function manage(User $user): bool
    {
        return $user->can('hub-spaces.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('hub-spaces.manage');
    }

    public function update(User $user, HubSpace $space): bool
    {
        return $user->can('hub-spaces.manage');
    }

    public function delete(User $user, HubSpace $space): bool
    {
        return $user->can('hub-spaces.manage');
    }
}
