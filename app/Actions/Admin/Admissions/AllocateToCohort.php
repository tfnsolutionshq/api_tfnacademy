<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Enrolments\SyncEnrolmentFromSeats;
use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\SeatReservation;
use App\Models\User;
use App\Notifications\CohortAllocationConfirmedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Allocates a paid, cohort-less application to an open cohort with seats available.
 * Idempotent: repeating it on an already-allocated application returns the existing state.
 */
final class AllocateToCohort
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SyncEnrolmentFromSeats $sync,
        private readonly CreateStudentUser $createStudentUser,
    ) {}

    public function handle(User $actor, Application $application, Cohort $cohort): Application
    {
        if (! in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)) {
            throw new UnprocessableEntityHttpException('Only paid applications can be allocated to a cohort.');
        }

        if ($application->programme_id !== $cohort->programme_id) {
            throw new UnprocessableEntityHttpException('The cohort does not belong to the same programme as this application.');
        }

        // Placed learners are moved, not allocated again: allocating would take a second seat.
        if ($application->status === ApplicationStatus::Enrolled && $application->cohort_id !== null && $application->cohort_id !== $cohort->id) {
            throw new ConflictHttpException('This learner is already in a cohort. Move them instead.');
        }

        // Idempotent: already in this cohort and active.
        if ($application->cohort_id === $cohort->id && $application->status === ApplicationStatus::Enrolled) {
            return $application;
        }

        $result = DB::transaction(function () use ($actor, $application, $cohort): Application {
            // Re-read under a lock: another request may have placed them since the checks above.
            $application = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($application->status === ApplicationStatus::Enrolled && $application->cohort_id !== null) {
                throw new ConflictHttpException('This learner is already in a cohort.');
            }

            /** @var Cohort $lockedCohort */
            $lockedCohort = Cohort::query()->whereKey($cohort->id)->lockForUpdate()->firstOrFail();

            if ($lockedCohort->status !== CohortStatus::Open) {
                throw new ConflictHttpException('The cohort is not open for enrolment.');
            }

            // Check for an already-converted seat (idempotent).
            $converted = SeatReservation::query()
                ->where('application_id', $application->id)
                ->where('cohort_id', $lockedCohort->id)
                ->where('status', SeatReservationStatus::Converted)
                ->first();

            if ($converted === null) {
                if ($lockedCohort->seats_available <= 0) {
                    throw new ConflictHttpException('No seats are currently available in this cohort.');
                }

                $lockedCohort->seats_taken += 1;
                $lockedCohort->save();

                SeatReservation::query()->create([
                    'cohort_id' => $lockedCohort->id,
                    'application_id' => $application->id,
                    'payment_id' => null,
                    'status' => SeatReservationStatus::Converted,
                    'converted_at' => CarbonImmutable::now('UTC'),
                ]);
            }

            $application->update([
                'cohort_id' => $lockedCohort->id,
                'status' => ApplicationStatus::Enrolled,
            ]);

            $this->sync->handle($application->refresh());

            $this->audit->record(
                actor: $actor,
                action: 'admissions.allocated',
                target: $application,
                metadata: ['cohort_id' => $lockedCohort->id, 'cohort_name' => $lockedCohort->name],
                text: "Allocated {$application->name} to cohort {$lockedCohort->name}",
            );

            return $application->refresh();
        });

        // Create student user outside the transaction so it doesn't block seat counters.
        $this->createStudentUser->handle($result);

        $result->loadMissing(['programme', 'cohort']);
        $result->notify(new CohortAllocationConfirmedNotification($result, $cohort));

        return $result;
    }
}
