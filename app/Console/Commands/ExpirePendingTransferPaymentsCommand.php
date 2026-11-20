<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Payments\ExpirePayment;
use App\Actions\Payments\ReleaseSeat;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Payment;
use App\Models\SeatReservation;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ExpirePendingTransferPaymentsCommand extends Command
{
    protected $signature = 'payments:expire-windows';

    protected $description = 'Expire unpaid bank transfer payment windows and release held cohort seats';

    public function handle(ExpirePayment $expirePayment, ReleaseSeat $releaseSeat): int
    {
        $now = CarbonImmutable::now('UTC');
        $expiredCount = 0;

        Payment::query()
            ->where('method', PaymentMethod::Transfer->value)
            ->where('status', PaymentStatus::Pending->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->chunkById(100, function ($payments) use ($expirePayment, &$expiredCount): void {
                foreach ($payments as $payment) {
                    $updated = $expirePayment->handle($payment);
                    if ($updated->status === PaymentStatus::Expired) {
                        $expiredCount++;
                    }
                }
            });

        $releasedOrphans = 0;
        SeatReservation::query()
            ->where('status', SeatReservationStatus::Held->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->whereHas('payment', function ($query): void {
                $query->whereIn('status', [
                    PaymentStatus::Expired->value,
                    PaymentStatus::Failed->value,
                ]);
            })
            ->chunkById(100, function ($reservations) use ($releaseSeat, &$releasedOrphans): void {
                foreach ($reservations as $reservation) {
                    $updated = $releaseSeat->handle($reservation);
                    if ($updated->status === SeatReservationStatus::Released) {
                        $releasedOrphans++;
                    }
                }
            });

        $this->info(sprintf(
            'Expired %d transfer payment(s); released %d orphaned seat reservation(s).',
            $expiredCount,
            $releasedOrphans,
        ));

        return self::SUCCESS;
    }
}
