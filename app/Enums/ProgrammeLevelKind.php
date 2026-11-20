<?php

declare(strict_types=1);

namespace App\Enums;

enum ProgrammeLevelKind: string
{
    case Beginner = 'Beginner';
    case Advanced = 'Advanced';
    case SingleCourse = 'Single course';
}
