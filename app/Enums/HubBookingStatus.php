<?php

declare(strict_types=1);

namespace App\Enums;

enum HubBookingStatus: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
}
