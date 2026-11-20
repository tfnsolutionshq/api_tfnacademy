<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SeatReservation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Moves a bank-transfer payment to awaiting_verification only. Never marks paid.
 */
final class MarkTransferMade
{
    public function handle(
        string $paymentReference,
        ?string $email = null,
        ?string $token = null,
    ): Payment {
        $normalizedRef = strtoupper(trim($paymentReference));

        $payment = Payment::query()
            ->with(['application.programme', 'application.cohort', 'promoCode'])
            ->where('reference', $normalizedRef)
            ->first();

        if ($payment === null) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        $application = $payment->application;
        if ($application === null) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        if ($email !== null && trim($email) !== '' && ! $application->matchesEmail($email)) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        if ($token !== null && trim($token) !== '' && ! $application->verifyStatusToken(trim($token))) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$normalizedRef]);
        }

        return DB::transaction(function () use ($payment): Payment {
            /** @var Payment $locked */
            $locked = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->method !== PaymentMethod::Transfer) {
                throw new ConflictHttpException('Only bank transfer payments can be marked as transfer made.');
            }

            if ($locked->status === PaymentStatus::AwaitingVerification) {
                return $locked->load(['application.programme', 'application.cohort', 'promoCode']);
            }

            if ($locked->status === PaymentStatus::Paid) {
                throw new ConflictHttpException('This payment has already been confirmed.');
            }

            if ($locked->status === PaymentStatus::Expired || ($locked->status === PaymentStatus::Pending && $locked->isWindowExpired())) {
                throw new ConflictHttpException('This payment window has expired. Please renew to get a new transfer window.');
            }

            if ($locked->status !== PaymentStatus::Pending) {
                throw new ConflictHttpException('This payment cannot be marked as transfer made.');
            }

            $locked->update([
                'status' => PaymentStatus::AwaitingVerification,
            ]);

            // Prevent the expiry sweep from releasing the held seat while finance verifies the transfer.
            SeatReservation::query()
                ->where('payment_id', $locked->id)
                ->where('status', SeatReservationStatus::Held)
                ->update(['expires_at' => null]);

            PaymentEvent::query()->create([
                'payment_id' => $locked->id,
                'event' => PaymentEventType::TransferMarkedMade,
                'from_status' => PaymentStatus::Pending->value,
                'to_status' => PaymentStatus::AwaitingVerification->value,
                'metadata' => [
                    'narration' => $locked->narration,
                ],
            ]);

            return $locked->refresh()->load(['application.programme', 'application.cohort', 'promoCode']);
        });
    }
}
