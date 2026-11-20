<?php

declare(strict_types=1);

namespace App\Enums;

enum SeatReservationStatus: string
{
    case Held = 'held';
    case Converted = 'converted';
    case Released = 'released';
}
