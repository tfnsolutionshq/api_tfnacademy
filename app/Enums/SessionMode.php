<?php

declare(strict_types=1);

namespace App\Enums;

enum SessionMode: string
{
    case InPerson = 'in_person';
    case Online = 'online';
}
