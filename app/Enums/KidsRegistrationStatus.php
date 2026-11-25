<?php

declare(strict_types=1);

namespace App\Enums;

enum KidsRegistrationStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Waitlisted = 'waitlisted';
    case Enrolled = 'enrolled';
    case Archived = 'archived';
}
