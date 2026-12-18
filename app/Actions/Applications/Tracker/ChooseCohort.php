<?php

declare(strict_types=1);

namespace App\Actions\Applications\Tracker;

use App\Actions\Audit\RecordAuditLog;
use App\Actions\Payments\ReleaseSeat;
use App\Actions\Payments\ReserveSeat;
use App\Enums\CohortStatus;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\SeatReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Points an unpaid application at another open cohort of its programme. A live seat hold moves with it and keeps
 * its expiry, so changing cohort never buys more time or holds two seats.
 */
final class ChooseCohort
{
    public function __construct(
        private readonly ReserveSeat $reserveSeat,
        private readonly ReleaseSeat $releaseSeat,
        private readonly RecordAuditLog $audit,
    ) {}

    public function handle(Application $application, string $cohortId, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): void
    {
        DB::transaction(function () use ($application, $cohortId, $actor, $ip, $userAgent): void {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if (! TrackerRules::canChooseCohort($locked) || TrackerRules::hasMoneyIn($locked)) {
                throw new ConflictHttpException('The cohort can no longer be changed for this application.');
            }

            $target = Cohort::query()->where('programme_id', $locked->programme_id)->whereKey($cohortId)->lockForUpdate()->first();

            if ($target === null) {
                throw ValidationException::withMessages(['cohort_id' => ['Choose a cohort of this programme.']]);
            }

            if ($locked->cohort_id === $target->id) {
                return;
            }

            if ($target->status !== CohortStatus::Open || $target->seats_available <= 0) {
                throw new ConflictHttpException('That cohort is not open or has no seats left.');
            }

            $previous = $locked->cohort_id === null ? null : Cohort::query()->find($locked->cohort_id);
            $hold = SeatReservation::query()
                ->where('application_id', $locked->id)
                ->where('status', SeatReservationStatus::Held->value)
                ->first();

            $pending = Payment::query()
                ->where('application_id', $locked->id)
                ->where('status', PaymentStatus::Pending->value)
                ->latest()
                ->first();

            // An open checkout or transfer was priced for the old cohort.
            if ($pending !== null && ! $pending->isWindowExpired() && $previous !== null
                && $previous->effectiveFeeKobo() !== $target->effectiveFeeKobo()) {
                throw new ConflictHttpException('That cohort has a different fee. Choose it after your current payment window ends.');
            }

            if ($hold !== null) {
                $this->releaseSeat->handle($hold);
            }

            $locked->update(['cohort_id' => $target->id]);

            if ($hold !== null && ($hold->expires_at === null || $hold->expires_at->isFuture())) {
                $payment = $hold->payment_id === null ? null : Payment::query()->find($hold->payment_id);
                $this->reserveSeat->handle($target, $locked, $payment, $hold->expires_at?->toImmutable());
            }

            $this->audit->handle(
                $actor,
                'application.cohort_chosen',
                $locked,
                ['from_cohort_id' => $previous?->id, 'to_cohort_id' => $target->id],
                $ip,
                $userAgent,
            );
        });
    }
}
