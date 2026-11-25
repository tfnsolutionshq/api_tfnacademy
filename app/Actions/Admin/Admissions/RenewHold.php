<?php

declare(strict_types=1);

namespace App\Actions\Admin\Admissions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ApplicationStatus;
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
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Renews the seat hold on a pending transfer payment, resetting the expiry window.
 */
final class RenewHold
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Application $application): Payment
    {
        if ($application->status !== ApplicationStatus::AwaitingPayment) {
            throw new UnprocessableEntityHttpException('Only applications awaiting payment can have their hold renewed.');
        }

        return DB::transaction(function () use ($actor, $application): Payment {
            /** @var Payment|null $payment */
            $payment = Payment::query()
                ->where('application_id', $application->id)
                ->where('method', PaymentMethod::Transfer->value)
                ->where('status', PaymentStatus::Pending->value)
                ->lockForUpdate()
                ->latest()
                ->first();

            if ($payment === null) {
                throw new ConflictHttpException('No pending transfer payment found for this application.');
            }

            $windowMinutes = (int) (Setting::query()->where('key', 'payment.window_minutes')->value('value') ?? config('tfn.payment_window_minutes', 30));
            $newExpiry = CarbonImmutable::now('UTC')->addMinutes($windowMinutes);

            $payment->update(['expires_at' => $newExpiry]);

            SeatReservation::query()
                ->where('payment_id', $payment->id)
                ->where('status', SeatReservationStatus::Held->value)
                ->update(['expires_at' => $newExpiry]);

            $this->audit->record(
                actor: $actor,
                action: 'admissions.hold_renewed',
                target: $application,
                metadata: [
                    'payment_id' => $payment->id,
                    'new_expiry' => $newExpiry->toIso8601String(),
                    'window_minutes' => $windowMinutes,
                ],
                text: "Renewed payment hold for {$application->name}",
            );

            return $payment->refresh();
        });
    }
}
