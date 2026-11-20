<?php

declare(strict_types=1);

namespace App\Enums;

enum CareerApplicationStatus: string
{
    case New = 'new';
    case Reviewed = 'reviewed';
    case Shortlisted = 'shortlisted';
    case Rejected = 'rejected';
    case Hired = 'hired';
}
