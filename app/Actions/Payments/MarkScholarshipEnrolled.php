<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Applications\TransitionApplicationStatus;
use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\SeatReservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Internal action for admin use: enrols a 100%-awarded scholarship application directly
 * without creating a payment, converting/taking a cohort seat transactionally.
 */
final class MarkScholarshipEnrolled
{
    public function __construct(
        private readonly TransitionApplicationStatus $transitionApplicationStatus,
    ) {}

    public function handle(
        Application $application,
        ?User $actor = null,
        ?string $note = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Application {
        return DB::transaction(function () use ($application, $actor, $note, $ipAddress, $userAgent): Application {
            /** @var Application $lockedApp */
            $lockedApp = Application::query()
                ->with(['scholarship', 'cohort', 'programme.openCohort'])
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedApp->type !== ApplicationType::Scholarship || $lockedApp->scholarship === null) {
                throw new DomainException('Only scholarship applications can be enrolled via MarkScholarshipEnrolled.');
            }

            if ($lockedApp->scholarship->percent !== 100) {
                throw new DomainException('Only 100% scholarship awards skip payment.');
            }

            if ($lockedApp->status === ApplicationStatus::Enrolled) {
                return $lockedApp;
            }

            if ($lockedApp->status !== ApplicationStatus::Awarded) {
                throw new ConflictHttpException('Scholarship application must be awarded before enrolment.');
            }

            /** @var Cohort|null $cohort */
            $cohort = $lockedApp->cohort ?? $lockedApp->programme?->openCohort;
            if ($cohort === null) {
                throw new ConflictHttpException('No open cohort is available for this programme.');
            }

            if ($lockedApp->cohort_id === null) {
                $lockedApp->update(['cohort_id' => $cohort->id]);
            }

            /** @var Cohort $lockedCohort */
            $lockedCohort = Cohort::query()
                ->whereKey($cohort->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCohort->seats_available <= 0) {
                throw new ConflictHttpException('No seats are currently available in this cohort.');
            }

            $lockedCohort->seats_taken += 1;
            $lockedCohort->save();

            SeatReservation::query()->create([
                'cohort_id' => $lockedCohort->id,
                'application_id' => $lockedApp->id,
                'payment_id' => null,
                'status' => SeatReservationStatus::Converted,
                'converted_at' => CarbonImmutable::now('UTC'),
            ]);

            return $this->transitionApplicationStatus->handle(
                $lockedApp,
                ApplicationStatus::Enrolled,
                $actor,
                $note,
                $ipAddress,
                $userAgent,
            );
        });
    }
}
