<?php

declare(strict_types=1);

namespace App\Enums;

enum ConsultationStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Matched = 'matched';
    case Closed = 'closed';
}
