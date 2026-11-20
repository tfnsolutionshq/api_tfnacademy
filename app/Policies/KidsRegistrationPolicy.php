<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\KidsRegistration;
use App\Models\User;

class KidsRegistrationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('kids-registrations.view-any');
    }

    public function view(User $user, KidsRegistration $registration): bool
    {
        return $user->can('kids-registrations.view');
    }

    public function update(User $user, KidsRegistration $registration): bool
    {
        return $user->can('kids-registrations.update');
    }

    public function export(User $user): bool
    {
        return $user->can('kids-registrations.export');
    }
}
