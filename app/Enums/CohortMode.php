<?php

declare(strict_types=1);

namespace App\Enums;

enum CohortMode: string
{
    case InPerson = 'in_person';
    case Hybrid = 'hybrid';
    case OnlineLive = 'online_live';
}
