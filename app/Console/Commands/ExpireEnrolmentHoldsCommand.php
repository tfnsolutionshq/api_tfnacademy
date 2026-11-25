<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Payments\ExpirePayment;
use App\Actions\Payments\ReleaseSeat;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\SeatReservation;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Releases expired seat holds that were created by admin without a payment,
 * and also those tied to expired/failed payments that the main job may have missed.
 * Online checkouts expire here too; a late gateway success is still recorded (seat if free, else queued).
 */
class ExpireEnrolmentHoldsCommand extends Command
{
    protected $signature = 'enrolments:expire-holds';

    protected $description = 'Release expired admin-created seat holds and payment-less holds';

    public function handle(ExpirePayment $expirePayment, ReleaseSeat $releaseSeat): int
    {
        $now = CarbonImmutable::now('UTC');
        $released = 0;
        $expired = 0;

        // Holds with a pending payment whose window has expired — expire the payment first.
        SeatReservation::query()
            ->where('status', SeatReservationStatus::Held->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->whereHas('payment', function ($query): void {
                $query->where('status', PaymentStatus::Pending->value);
            })
            ->with('payment')
            ->chunkById(100, function ($reservations) use ($expirePayment, &$expired): void {
                foreach ($reservations as $reservation) {
                    if ($reservation->payment !== null) {
                        $updated = $expirePayment->handle($reservation->payment);
                        if ($updated->status === PaymentStatus::Expired) {
                            $expired++;
                        }
                    }
                }
            });

        // Payment-less holds (admin-created) that have passed their expiry.
        SeatReservation::query()
            ->where('status', SeatReservationStatus::Held->value)
            ->whereNull('payment_id')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->chunkById(100, function ($reservations) use ($releaseSeat, &$released): void {
                foreach ($reservations as $reservation) {
                    $updated = $releaseSeat->handle($reservation);
                    if ($updated->status === SeatReservationStatus::Released) {
                        $released++;
                    }
                }
            });

        $this->info(sprintf(
            'Expired %d payment(s); released %d admin hold(s).',
            $expired,
            $released,
        ));

        return self::SUCCESS;
    }
}
