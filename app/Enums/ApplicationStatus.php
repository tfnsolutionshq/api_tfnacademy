<?php

declare(strict_types=1);

namespace App\Enums;

enum ApplicationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Enrolled = 'enrolled';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';
    case AssessmentPending = 'assessment_pending';
    case Assessed = 'assessed';
    case Awarded = 'awarded';
    case Declined = 'declined';
}
