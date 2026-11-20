<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\HubBooking;
use App\Models\User;

class HubBookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hub-bookings.view-any');
    }

    public function view(User $user, HubBooking $booking): bool
    {
        return $user->can('hub-bookings.view');
    }

    public function confirm(User $user, HubBooking $booking): bool
    {
        return $user->can('hub-bookings.confirm');
    }

    public function cancel(User $user, HubBooking $booking): bool
    {
        return $user->can('hub-bookings.cancel');
    }

    public function export(User $user): bool
    {
        return $user->can('hub-bookings.export');
    }
}
