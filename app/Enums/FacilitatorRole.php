<?php

declare(strict_types=1);

namespace App\Enums;

enum FacilitatorRole: string
{
    case Lead = 'lead';
    case CoFacilitator = 'co_facilitator';
    case Assistant = 'assistant';
    case Mentor = 'mentor';
}
