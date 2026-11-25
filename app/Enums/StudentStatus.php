<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A student's overall status (admin spec section 4). Derived from the account and its enrolments, never stored.
 * With several enrolments the first match in this order wins:
 * deactivated > active > awaiting allocation > awaiting payment > completed > none.
 */
enum StudentStatus: string
{
    case Deactivated = 'deactivated';
    case Active = 'active';
    case AwaitingAllocation = 'awaiting_allocation';
    case AwaitingPayment = 'awaiting_payment';
    case Completed = 'completed';
    // No live enrolment (none at all, or only withdrawn ones).
    case None = 'none';

    /**
     * Statuses that come from an enrolment, highest first.
     *
     * @return list<array{self, EnrolmentStatus}>
     */
    public static function precedence(): array
    {
        return [
            [self::Active, EnrolmentStatus::Active],
            [self::AwaitingAllocation, EnrolmentStatus::Paid],
            [self::AwaitingPayment, EnrolmentStatus::AwaitingPayment],
            [self::Completed, EnrolmentStatus::Completed],
        ];
    }

    /**
     * @param  iterable<EnrolmentStatus>  $enrolments
     */
    public static function derive(bool $accountActive, iterable $enrolments): self
    {
        if (! $accountActive) {
            return self::Deactivated;
        }

        $held = [];

        foreach ($enrolments as $status) {
            $held[$status->value] = true;
        }

        foreach (self::precedence() as [$student, $enrolment]) {
            if (isset($held[$enrolment->value])) {
                return $student;
            }
        }

        return self::None;
    }
}
