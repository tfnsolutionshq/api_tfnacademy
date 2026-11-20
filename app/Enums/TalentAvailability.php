<?php

declare(strict_types=1);

namespace App\Enums;

enum TalentAvailability: string
{
    case OpenToFullTime = 'Open to full-time';
    case OpenToContract = 'Open to contract';
    case AvailableForProjects = 'Available for projects';
}
