<?php

declare(strict_types=1);

namespace App\Support\Scholarships;

use App\Enums\ApplicationStatus;
use App\Enums\ScholarshipDecision;
use App\Models\Application;

/**
 * What an applicant is told about their scholarship application. Worked out from the stored status, the recorded test
 * score and the decision: the application's own status never becomes "awarded" (a decision moves it on to awaiting
 * payment, paid or enrolled), so "awarded" comes from the decision.
 */
enum ScholarshipApplicantStatus: string
{
    case UnderReview = 'under_review';
    case AwaitingTest = 'awaiting_test';
    case TestPassed = 'test_passed';
    case TestFailed = 'test_failed';
    case Awarded = 'awarded';
    case Declined = 'declined';
    case Closed = 'closed';

    public static function for(Application $application): self
    {
        $application->loadMissing('scholarshipDetail');
        $detail = $application->scholarshipDetail;

        if ($detail?->decision === ScholarshipDecision::Awarded) {
            return self::Awarded;
        }

        if ($detail?->decision === ScholarshipDecision::Declined || in_array($application->status, [ApplicationStatus::Declined, ApplicationStatus::Rejected], true)) {
            return self::Declined;
        }

        return match ($application->status) {
            ApplicationStatus::Draft, ApplicationStatus::Submitted, ApplicationStatus::UnderReview => self::UnderReview,
            ApplicationStatus::AssessmentPending => self::AwaitingTest,
            ApplicationStatus::Assessed => $detail?->test_score !== null && $detail->test_pass_mark !== null
                ? ($detail->test_score >= $detail->test_pass_mark ? self::TestPassed : self::TestFailed)
                : self::UnderReview,
            default => self::Closed,
        };
    }
}
