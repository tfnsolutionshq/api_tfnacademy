<?php

declare(strict_types=1);

namespace App\Enums;

enum CorporateContentSection: string
{
    case Formats = 'formats';
    case Customisation = 'customisation';
    case WhoWeTrain = 'who_we_train';
    case ProcessSteps = 'process_steps';
}
