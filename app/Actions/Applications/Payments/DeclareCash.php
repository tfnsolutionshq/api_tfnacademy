<?php

declare(strict_types=1);

namespace App\Actions\Applications\Payments;

use App\Actions\Applications\Tracker\TrackerRules;
use App\Actions\Applications\TransitionApplicationStatus;
use App\Actions\Payments\CalculateFee;
use App\Actions\Payments\ExpirePayment;
use App\Actions\Payments\RedeemPromoCode;
use App\Actions\Payments\ReserveSeat;
use App\Enums\ApplicationStatus;
use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PromoCode;
use App\Models\SeatReservation;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Records that the applicant will pay in cash: awaiting confirmation until staff confirm it. The seat is held for
 * the normal payment window only, by a hold with no payment so the existing sweep releases it.
 */
final class DeclareCash
{
    public function __construct(
        private readonly CalculateFee $calculateFee,
        private readonly ExpirePayment $expirePayment,
        private readonly RedeemPromoCode $redeemPromoCode,
        private readonly ReserveSeat $reserveSeat,
        private readonly TransitionApplicationStatus $transition,
    ) {}

    public function handle(Application $application, ?PromoCode $code): Payment
    {
        return DB::transaction(function () use ($application, $code): Payment {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            TrackerRules::assertCanPay($locked);
            $locked->load(['programme.openCohort', 'cohort', 'scholarship']);

            // Unfinished checkouts and transfers are closed, which also frees their seat and code use.
            Payment::query()->where('application_id', $locked->id)->where('status', PaymentStatus::Pending->value)->get()
                ->each(fn (Payment $pending) => $this->expirePayment->handle($pending));

            $cohort = $locked->cohort ?? $locked->programme?->openCohort;

            if ($cohort === null) {
                throw new ConflictHttpException('No open cohort is available for this programme.');
            }

            if ($locked->cohort_id === null) {
                $locked->update(['cohort_id' => $cohort->id]);
                $locked->setRelation('cohort', $cohort);
            }

            $campaign = $code?->isScholarship() ? null : $code;
            $amounts = $this->calculateFee->handle($locked, $campaign);

            $payment = Payment::query()->create([
                'reference' => 'CASH-'.strtoupper(Str::random(8)),
                'application_id' => $locked->id,
                'method' => PaymentMethod::Cash,
                'status' => PaymentStatus::AwaitingVerification,
                'fee_kobo' => $amounts['fee']->kobo(),
                'discount_kobo' => $amounts['discount']->kobo(),
                'amount_due_kobo' => $amounts['amount_due']->kobo(),
                'base_fee_kobo' => $amounts['base_fee']->kobo(),
                'discount_lines' => $amounts['discount_lines'],
                'promo_code_id' => $campaign?->id,
                'currency' => $amounts['currency'],
            ]);

            if ($campaign !== null) {
                $this->redeemPromoCode->handle($campaign, $payment, $locked, $amounts['discount']->kobo());
            }

            // A hold that is still live keeps its own expiry: declaring cash never extends it.
            $held = SeatReservation::query()->where('application_id', $locked->id)
                ->where('status', SeatReservationStatus::Held->value)->exists();

            if (! $held) {
                $this->reserveSeat->handle(
                    $cohort,
                    $locked,
                    null,
                    CarbonImmutable::now('UTC')->addMinutes(Setting::paymentWindowMinutes()),
                );
            }

            if ($locked->status !== ApplicationStatus::AwaitingPayment) {
                $this->transition->handle($locked, ApplicationStatus::AwaitingPayment);
            }

            PaymentEvent::query()->create([
                'payment_id' => $payment->id,
                'event' => PaymentEventType::Initiated,
                'from_status' => null,
                'to_status' => PaymentStatus::AwaitingVerification->value,
                'metadata' => ['method' => PaymentMethod::Cash->value, 'amount_due_kobo' => $payment->amount_due_kobo],
            ]);

            return $payment;
        });
    }
}
