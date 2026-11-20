<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\HubPrice;
use App\Models\User;

class HubPricePolicy
{
    public function manage(User $user): bool
    {
        return $user->can('hub-pricing.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('hub-pricing.manage');
    }

    public function update(User $user, HubPrice $price): bool
    {
        return $user->can('hub-pricing.manage');
    }

    public function delete(User $user, HubPrice $price): bool
    {
        return $user->can('hub-pricing.manage');
    }
}
