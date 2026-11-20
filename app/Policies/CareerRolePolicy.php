<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CareerRole;
use App\Models\User;

class CareerRolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('careers.view-any');
    }

    public function view(User $user, CareerRole $careerRole): bool
    {
        return $user->can('careers.view-any');
    }

    public function create(User $user): bool
    {
        return $user->can('careers.create');
    }

    public function update(User $user, CareerRole $careerRole): bool
    {
        return $user->can('careers.update');
    }

    public function delete(User $user, CareerRole $careerRole): bool
    {
        return $user->can('careers.delete');
    }
}
