<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\CohortStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\SeatReservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Atomically reserves a seat in a cohort using a pessimistic row lock (lockForUpdate).
 */
final class ReserveSeat
{
    public function handle(
        Cohort $cohort,
        Application $application,
        ?Payment $payment = null,
        ?CarbonImmutable $expiresAt = null,
    ): SeatReservation {
        return DB::transaction(function () use ($cohort, $application, $payment, $expiresAt): SeatReservation {
            /** @var Cohort $lockedCohort */
            $lockedCohort = Cohort::query()
                ->whereKey($cohort->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCohort->status !== CohortStatus::Open) {
                throw new ConflictHttpException('This cohort is not open for enrolment.');
            }

            $alreadyConfirmed = SeatReservation::query()
                ->where('application_id', $application->id)
                ->where('cohort_id', $lockedCohort->id)
                ->where('status', SeatReservationStatus::Converted)
                ->exists();

            if ($alreadyConfirmed) {
                throw new ConflictHttpException('A seat has already been confirmed for this application.');
            }

            // Adopt an admin-created hold (no payment) so this payment takes ownership.
            $existingHold = SeatReservation::query()
                ->where('application_id', $application->id)
                ->where('cohort_id', $lockedCohort->id)
                ->whereNull('payment_id')
                ->where('status', SeatReservationStatus::Held)
                ->lockForUpdate()
                ->first();

            if ($existingHold !== null) {
                $existingHold->update([
                    'payment_id' => $payment?->id,
                    'expires_at' => $expiresAt,
                ]);

                return $existingHold;
            }

            if ($lockedCohort->seats_available <= 0) {
                throw new ConflictHttpException('No seats are currently available in this cohort.');
            }

            $lockedCohort->seats_reserved += 1;
            $lockedCohort->save();

            return SeatReservation::query()->create([
                'cohort_id' => $lockedCohort->id,
                'application_id' => $application->id,
                'payment_id' => $payment?->id,
                'status' => SeatReservationStatus::Held,
                'expires_at' => $expiresAt,
            ]);
        });
    }
}
