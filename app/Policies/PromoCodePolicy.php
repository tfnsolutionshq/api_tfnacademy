<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PromoCode;
use App\Models\User;

class PromoCodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('promo-codes.view-any');
    }

    public function create(User $user): bool
    {
        return $user->can('promo-codes.create');
    }

    public function update(User $user, PromoCode $promoCode): bool
    {
        return $user->can('promo-codes.update');
    }

    public function delete(User $user, PromoCode $promoCode): bool
    {
        return $user->can('promo-codes.delete');
    }
}
