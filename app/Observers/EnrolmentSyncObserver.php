<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\Enrolments\SyncEnrolmentFromSeats;
use App\Models\Application;
use App\Models\SeatReservation;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Keeps enrolments in step with seat reservations. Runs inside the live payment transaction,
 * so it uses a savepoint and swallows its own errors: it must never fail a payment.
 * `enrolments:backfill` repairs anything that was missed.
 */
final class EnrolmentSyncObserver
{
    public function __construct(
        private readonly SyncEnrolmentFromSeats $sync,
    ) {}

    public function saved(SeatReservation $reservation): void
    {
        try {
            DB::transaction(function () use ($reservation): void {
                $application = Application::query()->find($reservation->application_id);

                if ($application !== null) {
                    $this->sync->handle($application);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
