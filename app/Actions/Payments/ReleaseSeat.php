<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\SeatReservationStatus;
use App\Models\Cohort;
use App\Models\SeatReservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Idempotently releases a held seat reservation and decrements cohort seats_reserved.
 */
final class ReleaseSeat
{
    public function handle(SeatReservation $reservation): SeatReservation
    {
        return DB::transaction(function () use ($reservation): SeatReservation {
            /** @var SeatReservation $lockedReservation */
            $lockedReservation = SeatReservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status !== SeatReservationStatus::Held) {
                return $lockedReservation;
            }

            /** @var Cohort $cohort */
            $cohort = Cohort::query()
                ->whereKey($lockedReservation->cohort_id)
                ->lockForUpdate()
                ->firstOrFail();

            $cohort->seats_reserved = max(0, $cohort->seats_reserved - 1);
            $cohort->save();

            $lockedReservation->update([
                'status' => SeatReservationStatus::Released,
                'released_at' => CarbonImmutable::now('UTC'),
            ]);

            return $lockedReservation->refresh();
        });
    }
}
