<?php

declare(strict_types=1);

namespace App\Actions\Enrolments;

use App\Actions\Students\LinkStudentEnrolments;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\SeatReservation;
use App\Models\User;

/**
 * Derives an application's enrolment from its seat reservations (the source of truth for seats).
 * Idempotent; `completed` and `withdrawn` are admin-owned states that are never overwritten.
 */
final class SyncEnrolmentFromSeats
{
    /**
     * @return 'created'|'updated'|'unchanged'|'skipped'
     */
    public function handle(Application $application, bool $dryRun = false): string
    {
        $reservations = SeatReservation::query()
            ->where('application_id', $application->getKey())
            ->latest()
            ->get();

        $converted = $reservations->firstWhere('status', SeatReservationStatus::Converted);
        $held = $reservations->firstWhere('status', SeatReservationStatus::Held);
        $isPaid = in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true);

        $enrolment = Enrolment::query()->where('application_id', $application->getKey())->first();

        if ($enrolment === null && $reservations->isEmpty() && ! $isPaid) {
            return 'skipped';
        }

        if ($enrolment !== null && in_array($enrolment->status, [EnrolmentStatus::Completed, EnrolmentStatus::Withdrawn], true)) {
            return 'unchanged';
        }

        [$status, $cohortId] = match (true) {
            $converted !== null => [EnrolmentStatus::Active, $converted->cohort_id],
            $isPaid => [EnrolmentStatus::Paid, null],
            $held !== null => [EnrolmentStatus::AwaitingPayment, $held->cohort_id],
            default => [EnrolmentStatus::AwaitingPayment, null],
        };

        $enrolment ??= new Enrolment(['application_id' => $application->getKey()]);

        $enrolment->fill([
            'programme_id' => $application->programme_id,
            'cohort_id' => $cohortId,
            'status' => $status,
        ]);

        // One email is one student account: attach to it if it already exists.
        $enrolment->user_id ??= User::query()
            ->students()
            ->whereRaw('LOWER(email) = ?', [LinkStudentEnrolments::normalise($application->email)])
            ->first()?->id;

        if ($status === EnrolmentStatus::Active && $enrolment->activated_at === null) {
            $enrolment->activated_at = $converted->converted_at ?? now('UTC');
        }

        if ($enrolment->exists && ! $enrolment->isDirty()) {
            return 'unchanged';
        }

        $result = $enrolment->exists ? 'updated' : 'created';

        if (! $dryRun) {
            $enrolment->save();
        }

        return $result;
    }
}
