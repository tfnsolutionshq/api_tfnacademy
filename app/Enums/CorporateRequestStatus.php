<?php

declare(strict_types=1);

namespace App\Enums;

enum CorporateRequestStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case ProposalSent = 'proposal_sent';
    case Won = 'won';
    case Lost = 'lost';
}
