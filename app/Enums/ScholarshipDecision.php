<?php

declare(strict_types=1);

namespace App\Enums;

enum ScholarshipDecision: string
{
    case Pending = 'pending';
    case Awarded = 'awarded';
    case Declined = 'declined';
}
