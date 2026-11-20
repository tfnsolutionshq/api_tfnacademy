<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Issues a fresh transfer window and narration for an expired bank-transfer payment.
 */
final class RenewPayment
{
    public function __construct(
        private readonly ReserveSeat $reserveSeat,
        private readonly ReleaseSeat $releaseSeat,
    ) {}

    public function handle(
        string $paymentReference,
        ?string $email = null,
        ?string $token = null,
    ): Payment {
        $normalizedRef = strtoupper(trim($paymentReference));

        $payment = Payment::query()
            ->with(['application.programme.openCohort', 'application.cohort', 'promoCode'])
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
                throw new ConflictHttpException('Only bank transfer payments can be renewed.');
            }

            if ($locked->status === PaymentStatus::Pending && ! $locked->isWindowExpired()) {
                throw new ConflictHttpException('This payment window is still active.');
            }

            if (! in_array($locked->status, [PaymentStatus::Expired, PaymentStatus::Pending], true)) {
                throw new ConflictHttpException('This payment cannot be renewed.');
            }

            $heldReservations = SeatReservation::query()
                ->where('payment_id', $locked->id)
                ->where('status', SeatReservationStatus::Held)
                ->get();

            foreach ($heldReservations as $reservation) {
                $this->releaseSeat->handle($reservation);
            }

            /** @var Application $app */
            $app = Application::query()
                ->with(['programme.openCohort', 'cohort'])
                ->whereKey($locked->application_id)
                ->firstOrFail();

            /** @var Cohort|null $cohort */
            $cohort = $app->cohort ?? $app->programme?->openCohort;
            if ($cohort === null) {
                throw new ConflictHttpException('No open cohort is available for this programme.');
            }

            $oldNarration = $locked->narration;
            $fromStatus = $locked->status->value;
            $newExpiresAt = CarbonImmutable::now('UTC')->addMinutes(Setting::paymentWindowMinutes());

            $newNarration = ReferenceGenerator::generate(
                'TFN',
                static fn (string $candidate): bool => $candidate === $oldNarration
                    || Payment::withTrashed()->where('narration', $candidate)->exists(),
            );

            $this->reserveSeat->handle($cohort, $app, $locked, $newExpiresAt);

            $locked->update([
                'status' => PaymentStatus::Pending,
                'narration' => $newNarration,
                'expires_at' => $newExpiresAt,
            ]);

            PaymentEvent::query()->create([
                'payment_id' => $locked->id,
                'event' => PaymentEventType::Renewed,
                'from_status' => $fromStatus,
                'to_status' => PaymentStatus::Pending->value,
                'metadata' => [
                    'old_narration' => $oldNarration,
                    'new_narration' => $newNarration,
                    'expires_at' => $newExpiresAt->toIso8601String(),
                ],
            ]);

            return $locked->refresh()->load(['application.programme', 'application.cohort', 'promoCode']);
        });
    }
}
