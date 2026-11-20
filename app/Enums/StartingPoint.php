<?php

declare(strict_types=1);

namespace App\Enums;

enum StartingPoint: string
{
    case Beginner = 'Beginner';
    case Advanced = 'Advanced';
    case Unsure = 'Unsure';
}
