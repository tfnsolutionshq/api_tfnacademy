<?php

declare(strict_types=1);

namespace App\Enums;

enum InboxAction: string
{
    case Approve = 'approve';
    case Decline = 'decline';
    case SendTest = 'send-test';
    case MarkProposalSent = 'mark-proposal-sent';
    case MarkReplied = 'mark-replied';
    case Shortlist = 'shortlist';
    case Reject = 'reject';
    case Confirm = 'confirm';
    case Waitlist = 'waitlist';
}
