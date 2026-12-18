<?php

declare(strict_types=1);

namespace App\Actions\Applications\Payments;

use App\Actions\Audit\RecordAuditLog;
use App\Actions\Payments\ReleaseSeat;
use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SeatReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Withdraws a cash claim nobody has confirmed. There is no "cancelled" status, so it becomes failed.
 */
final class CancelCashClaim
{
    public function __construct(
        private readonly ReleaseSeat $releaseSeat,
        private readonly RecordAuditLog $audit,
    ) {}

    public function handle(Payment $payment, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): Payment
    {
        return DB::transaction(function () use ($payment, $actor, $ip, $userAgent): Payment {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->method !== PaymentMethod::Cash) {
                throw new ConflictHttpException('Only an unconfirmed cash payment can be cancelled.');
            }

            if ($locked->status === PaymentStatus::Failed) {
                return $locked;
            }

            if ($locked->status !== PaymentStatus::AwaitingVerification) {
                throw new ConflictHttpException('Only an unconfirmed cash payment can be cancelled.');
            }

            $locked->update(['status' => PaymentStatus::Failed]);

            // Only the hold this claim made. An older one belongs to whoever made it and runs out on its own.
            SeatReservation::query()
                ->where('application_id', $locked->application_id)
                ->where('status', SeatReservationStatus::Held->value)
                ->whereNull('payment_id')
                ->where('created_at', '>=', $locked->created_at)
                ->get()
                ->each(fn (SeatReservation $hold) => $this->releaseSeat->handle($hold));

            PaymentEvent::query()->create([
                'payment_id' => $locked->id,
                'event' => PaymentEventType::Failed,
                'from_status' => PaymentStatus::AwaitingVerification->value,
                'to_status' => PaymentStatus::Failed->value,
                'metadata' => ['reason' => 'Cancelled by the applicant'],
            ]);

            $this->audit->handle($actor, 'payment.cash_claim_cancelled', $locked, ['reference' => $locked->reference], $ip, $userAgent);

            return $locked;
        });
    }
}
