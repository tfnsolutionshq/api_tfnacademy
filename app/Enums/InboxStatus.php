<?php

declare(strict_types=1);

namespace App\Enums;

enum InboxStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
}
