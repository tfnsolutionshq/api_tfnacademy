<?php

declare(strict_types=1);

namespace App\Enums;

enum CohortStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Completed = 'completed';
    case Draft = 'draft';
    case Running = 'running';
}
