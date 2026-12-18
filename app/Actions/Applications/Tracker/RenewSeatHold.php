<?php

declare(strict_types=1);

namespace App\Actions\Applications\Tracker;

use App\Actions\Audit\RecordAuditLog;
use App\Actions\Payments\ReleaseSeat;
use App\Actions\Payments\RenewPayment;
use App\Actions\Payments\ReserveSeat;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Payment;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Holds a seat again after the hold has run out. A bank transfer is renewed by the existing payment action;
 * a hold that never had a payment (staff approval, partial scholarship) is reserved again.
 */
final class RenewSeatHold
{
    public function __construct(
        private readonly RenewPayment $renewPayment,
        private readonly ReserveSeat $reserveSeat,
        private readonly ReleaseSeat $releaseSeat,
        private readonly RecordAuditLog $audit,
    ) {}

    public function handle(Application $application, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): void
    {
        DB::transaction(function () use ($application, $actor, $ip, $userAgent): void {
            $locked = Application::query()->with(['programme.openCohort', 'cohort'])
                ->whereKey($application->id)->lockForUpdate()->firstOrFail();
            TrackerRules::assertCanPay($locked);

            $holds = SeatReservation::query()
                ->where('application_id', $locked->id)
                ->where('status', SeatReservationStatus::Held->value)
                ->get();

            if ($holds->contains(static fn (SeatReservation $hold): bool => $hold->expires_at === null || $hold->expires_at->isFuture())) {
                throw new ConflictHttpException('Your seat is still held.');
            }

            // Expired but not yet swept by the scheduler.
            foreach ($holds as $hold) {
                $this->releaseSeat->handle($hold);
            }

            $payment = Payment::query()->where('application_id', $locked->id)->latest()->orderByDesc('id')->first();

            if ($payment !== null) {
                if ($payment->method !== PaymentMethod::Transfer
                    || ! in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Expired], true)) {
                    throw new ConflictHttpException('Start a new payment to hold a seat again.');
                }

                $this->renewPayment->handle($payment->reference);
            } else {
                $this->reserveAgain($locked);
            }

            $this->audit->handle($actor, 'application.hold_renewed', $locked, [], $ip, $userAgent);
        });
    }

    private function reserveAgain(Application $application): void
    {
        $hadHold = SeatReservation::query()->where('application_id', $application->id)->exists();
        $cohort = $application->cohort ?? $application->programme?->openCohort;

        if (! $hadHold || $cohort === null) {
            throw new ConflictHttpException('There is no seat hold to renew.');
        }

        $this->reserveSeat->handle(
            $cohort,
            $application,
            null,
            CarbonImmutable::now('UTC')->addMinutes(Setting::paymentWindowMinutes()),
        );
    }
}
