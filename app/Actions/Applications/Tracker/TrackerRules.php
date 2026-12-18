<?php

declare(strict_types=1);

namespace App\Actions\Applications\Tracker;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\Payment;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * What an applicant may still change. Money that has been paid or claimed freezes everything.
 */
final class TrackerRules
{
    public static function hasMoneyIn(Application $application): bool
    {
        return Payment::query()
            ->where('application_id', $application->id)
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::AwaitingVerification->value])
            ->exists();
    }

    /** Mirrors the statuses the payment endpoint accepts. */
    public static function canPay(Application $application): bool
    {
        $allowed = $application->type === ApplicationType::Paid
            ? [ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::AwaitingPayment]
            : [ApplicationStatus::Awarded, ApplicationStatus::AwaitingPayment];

        return in_array($application->status, $allowed, true);
    }

    public static function canChooseCohort(Application $application): bool
    {
        return in_array($application->status, [
            ApplicationStatus::Submitted,
            ApplicationStatus::UnderReview,
            ApplicationStatus::AwaitingPayment,
            ApplicationStatus::AssessmentPending,
            ApplicationStatus::Assessed,
            ApplicationStatus::Awarded,
        ], true);
    }

    public static function assertCanPay(Application $application): void
    {
        if (! self::canPay($application) || self::hasMoneyIn($application)) {
            throw new ConflictHttpException('This can no longer be changed for this application.');
        }
    }
}
