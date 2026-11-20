<?php

declare(strict_types=1);

namespace App\Enums;

enum TrainingEnvironment: string
{
    case InPerson = 'inperson';
    case Remote = 'remote';
}
