<?php

declare(strict_types=1);

namespace App\Actions\Applications\Tracker;

use App\Actions\Payments\CalculateFee;
use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\ApplicationCode;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\SeatReservation;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The applicant's own view of one application. Nothing personal and nothing from staff decisions.
 */
final class BuildTracker
{
    private const STEPS = [
        'application_received' => 'Application received',
        'payment' => 'Payment',
        'cohort' => 'Cohort',
        'start_learning' => 'Start learning',
    ];

    public function __construct(private readonly CalculateFee $calculateFee) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Application $application): array
    {
        $application->loadMissing(['programme.openCohort', 'cohort', 'scholarship', 'scholarshipDetail']);

        $payments = Payment::query()->where('application_id', $application->id)->latest()->orderByDesc('id')->get();
        $payment = $payments->firstWhere('status', PaymentStatus::Paid)
            ?? $payments->firstWhere('status', PaymentStatus::AwaitingVerification)
            ?? $payments->first();
        $hold = SeatReservation::query()
            ->where('application_id', $application->id)
            ->where('status', SeatReservationStatus::Held->value)
            ->latest()
            ->first();
        $saved = ApplicationCode::query()->with('promoCode')->where('application_id', $application->id)->first();
        $moneyIn = $payment !== null && in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::AwaitingVerification], true);
        $canPay = ! $moneyIn && TrackerRules::canPay($application);
        $expiresAt = $hold?->expires_at;
        $secondsLeft = $expiresAt === null ? null : max(0, (int) CarbonImmutable::now('UTC')->diffInSeconds($expiresAt, false));

        return [
            'reference' => $application->reference,
            'type' => $application->type->value,
            'status' => $application->status->value,
            'programme' => $application->programme === null ? null : [
                'name' => $application->programme->name,
                'slug' => $application->programme->slug,
            ],
            'step' => $this->step($application),
            ...$this->amounts($application, $payment, $saved, $moneyIn),
            'code' => $saved?->promoCode === null ? null : [
                'code' => $saved->promoCode->code,
                'valid' => $moneyIn || $this->usable($saved->promoCode, $payments->firstWhere('status', PaymentStatus::Pending)),
            ],
            'hold' => [
                'held' => $hold !== null && ($secondsLeft === null || $secondsLeft > 0),
                'hold_expires_at' => $expiresAt?->toIso8601String(),
                'seconds_remaining' => $secondsLeft,
                'server_time' => CarbonImmutable::now('UTC')->toIso8601String(),
            ],
            'preferred_cohort' => $application->cohort === null ? null : $this->cohort($application->cohort),
            'payment' => $payment === null ? null : [
                'reference' => $payment->reference,
                'method' => $payment->method->value,
                'status' => $payment->status->value,
            ],
            'pending_claims' => [
                'bank_transfer' => $payments->contains(static fn (Payment $p): bool => $p->method === PaymentMethod::Transfer
                    && $p->status === PaymentStatus::AwaitingVerification),
                'cash' => $payments->contains(static fn (Payment $p): bool => $p->method === PaymentMethod::Cash
                    && $p->status === PaymentStatus::AwaitingVerification),
            ],
            'actions' => [
                'can_apply_code' => $canPay,
                'can_choose_cohort' => ! $moneyIn && TrackerRules::canChooseCohort($application),
                'can_renew_hold' => $canPay && $hold === null
                    && ($payment === null ? SeatReservation::query()->where('application_id', $application->id)->exists()
                        : $payment->method === PaymentMethod::Transfer),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cohort(Cohort $cohort): array
    {
        return [
            'id' => $cohort->id,
            'name' => $cohort->name,
            'mode' => $cohort->mode?->value,
            'venue' => $cohort->venue,
            'start_date' => $cohort->start_date?->toDateString(),
            'end_date' => $cohort->end_date?->toDateString(),
        ];
    }

    private function usable(PromoCode $code, ?Payment $pending): bool
    {
        return $code->isValidAt(CarbonImmutable::now('UTC'), checkLimit: $pending?->promo_code_id !== $code->id);
    }

    /**
     * A payment that exists is what will be charged, unless the saved code has changed since it was created.
     *
     * @return array<string, mixed>
     */
    private function amounts(Application $application, ?Payment $payment, ?ApplicationCode $saved, bool $moneyIn): array
    {
        $live = $payment !== null && $payment->status === PaymentStatus::Pending && ! $payment->isWindowExpired();
        $codeChanged = $live && $saved !== null
            && $saved->promo_code_id !== $payment->promo_code_id
            && $saved->updated_at->greaterThanOrEqualTo($payment->created_at);

        if ($payment !== null && ($moneyIn || ($live && ! $codeChanged))) {
            $currency = $payment->currency;
            $base = $payment->base_fee_kobo ?? $payment->fee_kobo;
            $due = $payment->amount_due_kobo;
            $lines = $payment->discount_lines ?? [];
        } else {
            if ($application->cohort === null && $application->programme?->openCohort !== null) {
                $application = (clone $application)->setRelation('cohort', $application->programme->openCohort);
            }

            $code = $saved?->promoCode;
            $amounts = $this->calculateFee->handle($application, $code !== null && $this->usable($code, $live ? $payment : null) ? $code : null);
            $currency = $amounts['currency'];
            $base = $amounts['base_fee']->kobo();
            $due = $amounts['amount_due']->kobo();
            $lines = $amounts['discount_lines'];
        }

        $money = static fn (int $kobo): string => Money::fromKobo($kobo, $currency)->format();

        return [
            'currency' => $currency,
            'fee_kobo' => $base,
            'fee' => $money($base),
            'discount_kobo' => max(0, $base - $due),
            'discount' => $money(max(0, $base - $due)),
            'amount_due_kobo' => $due,
            'amount_due' => $money($due),
            'discount_lines' => $lines,
        ];
    }

    /**
     * @return array{current: string|null, steps: list<array{key: string, label: string, state: string}>}
     */
    private function step(Application $application): array
    {
        $current = match ($application->status) {
            ApplicationStatus::Enrolled => 'start_learning',
            ApplicationStatus::Paid => 'cohort',
            ApplicationStatus::AwaitingPayment, ApplicationStatus::Awarded => 'payment',
            ApplicationStatus::Draft, ApplicationStatus::Submitted, ApplicationStatus::UnderReview => $application->type === ApplicationType::Paid ? 'payment' : 'application_received',
            ApplicationStatus::AssessmentPending, ApplicationStatus::Assessed => 'application_received',
            ApplicationStatus::Rejected, ApplicationStatus::Withdrawn, ApplicationStatus::Declined, ApplicationStatus::Expired => null,
        };

        $position = $current === null ? null : array_search($current, array_keys(self::STEPS), true);
        $steps = [];

        foreach (array_keys(self::STEPS) as $index => $key) {
            $steps[] = [
                'key' => $key,
                'label' => self::STEPS[$key],
                'state' => match (true) {
                    $position === null => 'upcoming',
                    $index < $position => 'done',
                    $index === $position => 'current',
                    default => 'upcoming',
                },
            ];
        }

        return ['current' => $current, 'steps' => $steps];
    }
}
