<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\PaymentEventType;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SeatReservation;
use Illuminate\Support\Facades\DB;

/**
 * Expires an unpaid pending payment window, logs the event, and releases any held seat.
 */
final class ExpirePayment
{
    public function __construct(
        private readonly ReleaseSeat $releaseSeat,
    ) {}

    public function handle(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment): Payment {
            /** @var Payment $locked */
            $locked = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending) {
                return $locked;
            }

            $locked->update([
                'status' => PaymentStatus::Expired,
            ]);

            PaymentEvent::query()->create([
                'payment_id' => $locked->id,
                'event' => PaymentEventType::Expired,
                'from_status' => PaymentStatus::Pending->value,
                'to_status' => PaymentStatus::Expired->value,
                'metadata' => [
                    'method' => $locked->method->value,
                    'narration' => $locked->narration,
                    'expired_at' => $locked->expires_at?->toIso8601String(),
                ],
            ]);

            $reservations = SeatReservation::query()
                ->where('payment_id', $locked->id)
                ->where('status', SeatReservationStatus::Held)
                ->get();

            foreach ($reservations as $reservation) {
                $this->releaseSeat->handle($reservation);
            }

            return $locked->refresh();
        });
    }
}
