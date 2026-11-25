<?php

declare(strict_types=1);

namespace App\Enums;

enum HubBookingStatus: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Paid = 'paid';
    case CheckedIn = 'checked_in';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function label(): string
    {
        return str_replace('_', '-', $this->value);
    }
}
