<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Moves an application's cohort pointer to a new open cohort (without taking a seat).
 * Used for applicants whose original cohort was started or closed before they paid.
 * The seat is not reserved here; ReserveSeat is called when the applicant initiates payment.
 */
final class ReassignCohort
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Application $application, Cohort $cohort): Application
    {
        if (! in_array($application->status, [
            ApplicationStatus::Submitted,
            ApplicationStatus::UnderReview,
            ApplicationStatus::AwaitingPayment,
        ], true)) {
            throw new UnprocessableEntityHttpException('Only unpaid applications can have their cohort reassigned.');
        }

        if ($application->programme_id !== $cohort->programme_id) {
            throw new UnprocessableEntityHttpException('The cohort does not belong to the same programme as this application.');
        }

        return DB::transaction(function () use ($actor, $application, $cohort): Application {
            /** @var Cohort $lockedCohort */
            $lockedCohort = Cohort::query()->whereKey($cohort->id)->lockForUpdate()->firstOrFail();

            if ($lockedCohort->status !== CohortStatus::Open) {
                throw new ConflictHttpException('Only open cohorts can be assigned to unpaid applications.');
            }

            $oldCohortId = $application->cohort_id;
            $application->update(['cohort_id' => $lockedCohort->id]);

            $this->audit->record(
                actor: $actor,
                action: 'admissions.cohort_reassigned',
                target: $application,
                metadata: [
                    'from_cohort_id' => $oldCohortId,
                    'to_cohort_id' => $lockedCohort->id,
                    'to_cohort_name' => $lockedCohort->name,
                ],
                text: "Reassigned {$application->name} to cohort {$lockedCohort->name}",
            );

            return $application->refresh();
        });
    }
}
