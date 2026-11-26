<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Applications\TransitionApplicationStatus;
use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PromoCode;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Services\Payments\PaymentGateway;
use App\Support\Integrations;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Initiates a server-computed online or bank-transfer payment for an application,
 * reserving a cohort seat transactionally with pessimistic locking.
 */
final class InitiatePayment
{
    public function __construct(
        private readonly CalculateFee $calculateFee,
        private readonly RedeemPromoCode $redeemPromoCode,
        private readonly ReserveSeat $reserveSeat,
        private readonly ReleaseSeat $releaseSeat,
        private readonly ExpirePayment $expirePayment,
        private readonly TransitionApplicationStatus $transitionApplicationStatus,
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * @return array{payment: Payment, authorization_url: string|null}
     */
    public function handle(
        string $applicationReference,
        PaymentMethod $method,
        ?string $promoCodeString = null,
        ?string $callbackUrl = null,
        ?string $email = null,
        ?string $token = null,
    ): array {
        if ($method === PaymentMethod::Online && ! Integrations::enabled('paystack')) {
            throw new ConflictHttpException('Online payment is not available at the moment. Please pay by bank transfer.');
        }

        $normalizedRef = strtoupper(trim($applicationReference));

        $application = Application::query()
            ->with(['programme.openCohort', 'cohort', 'scholarship'])
            ->where('reference', $normalizedRef)
            ->first();

        if ($application === null) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        if ($email !== null && trim($email) !== '' && ! $application->matchesEmail($email)) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        if ($token !== null && trim($token) !== '' && ! $application->verifyStatusToken(trim($token))) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        $this->assertApplicationEligible($application);

        $promoCode = $this->resolvePromoCode($promoCodeString, $application);

        /** @var Payment $payment */
        $payment = DB::transaction(function () use ($application, $method, $promoCode): Payment {
            /** @var Application $lockedApp */
            $lockedApp = Application::query()
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedApp->loadMissing(['programme.openCohort', 'cohort', 'scholarship']);
            $this->assertApplicationEligible($lockedApp);

            $hasBlockingPayment = Payment::query()
                ->where('application_id', $lockedApp->id)
                ->whereIn('status', [
                    PaymentStatus::Paid->value,
                    PaymentStatus::AwaitingVerification->value,
                ])
                ->exists();

            if ($hasBlockingPayment) {
                throw new ConflictHttpException('A payment is already confirmed or awaiting verification for this application.');
            }

            // Release any prior unpaid pending attempts by this same applicant before creating a new one.
            $priorPending = Payment::query()
                ->where('application_id', $lockedApp->id)
                ->where('status', PaymentStatus::Pending->value)
                ->get();

            foreach ($priorPending as $oldPayment) {
                $this->expirePayment->handle($oldPayment);
            }

            /** @var Cohort|null $cohort */
            $cohort = $lockedApp->cohort ?? $lockedApp->programme?->openCohort;
            if ($cohort === null) {
                throw new ConflictHttpException('No open cohort is available for this programme.');
            }

            if ($lockedApp->cohort_id === null) {
                $lockedApp->update(['cohort_id' => $cohort->id]);
                $lockedApp->setRelation('cohort', $cohort);
            }

            $amounts = $this->calculateFee->handle($lockedApp, $promoCode);

            $paymentReference = ReferenceGenerator::generate(
                'PAY',
                static fn (string $candidate): bool => Payment::withTrashed()
                    ->where('reference', $candidate)
                    ->exists(),
                digits: 6,
            );

            $narration = null;
            // Both methods hold the seat for the payment window; a late gateway success is still recorded.
            $expiresAt = CarbonImmutable::now('UTC')->addMinutes(Setting::paymentWindowMinutes());

            if ($method === PaymentMethod::Transfer) {
                $narration = ReferenceGenerator::generate(
                    'TFN',
                    static fn (string $candidate): bool => Payment::withTrashed()
                        ->where('narration', $candidate)
                        ->exists(),
                );
            }

            $payment = Payment::query()->create([
                'reference' => $paymentReference,
                'application_id' => $lockedApp->id,
                'method' => $method,
                'status' => PaymentStatus::Pending,
                'fee_kobo' => $amounts['fee']->kobo(),
                'discount_kobo' => $amounts['discount']->kobo(),
                'amount_due_kobo' => $amounts['amount_due']->kobo(),
                'base_fee_kobo' => $amounts['base_fee']->kobo(),
                'discount_lines' => $amounts['discount_lines'],
                'promo_code_id' => $promoCode?->id,
                'currency' => $amounts['currency'],
                'narration' => $narration,
                'expires_at' => $expiresAt,
                'gateway' => $method === PaymentMethod::Online ? $this->gateway->name() : null,
            ]);

            if ($promoCode !== null) {
                $this->redeemPromoCode->handle(
                    $promoCode,
                    $payment,
                    $lockedApp,
                    $amounts['discount']->kobo(),
                );
            }

            $this->reserveSeat->handle($cohort, $lockedApp, $payment, $expiresAt);

            if ($lockedApp->status !== ApplicationStatus::AwaitingPayment) {
                $this->transitionApplicationStatus->handle(
                    $lockedApp,
                    ApplicationStatus::AwaitingPayment,
                );
            }

            PaymentEvent::query()->create([
                'payment_id' => $payment->id,
                'event' => PaymentEventType::Initiated,
                'from_status' => null,
                'to_status' => PaymentStatus::Pending->value,
                'metadata' => array_filter([
                    'method' => $method->value,
                    'fee_kobo' => $payment->fee_kobo,
                    'discount_kobo' => $payment->discount_kobo,
                    'amount_due_kobo' => $payment->amount_due_kobo,
                    'promo_code' => $promoCode?->code,
                    'narration' => $narration,
                    'expires_at' => $expiresAt->toIso8601String(),
                ], static fn (mixed $v): bool => $v !== null),
            ]);

            return $payment;
        });

        $authorizationUrl = null;
        if ($method === PaymentMethod::Online) {
            try {
                $initResult = $this->gateway->initialize($payment, $application, $callbackUrl);

                $payment->update([
                    'gateway' => $initResult->gateway,
                    'gateway_reference' => $initResult->gatewayReference,
                    'gateway_payload' => ['initialize' => $initResult->payload],
                ]);

                PaymentEvent::query()->create([
                    'payment_id' => $payment->id,
                    'event' => PaymentEventType::GatewayInitialized,
                    'from_status' => PaymentStatus::Pending->value,
                    'to_status' => PaymentStatus::Pending->value,
                    'metadata' => [
                        'gateway' => $initResult->gateway,
                        'gateway_reference' => $initResult->gatewayReference,
                    ],
                ]);

                $authorizationUrl = $initResult->authorizationUrl;
            } catch (Throwable $e) {
                $this->markInitializationFailed($payment);

                throw $e;
            }
        }

        $payment->load(['application.programme', 'application.cohort', 'promoCode']);

        return [
            'payment' => $payment,
            'authorization_url' => $authorizationUrl,
        ];
    }

    private function assertApplicationEligible(Application $application): void
    {
        if ($application->type === ApplicationType::Paid) {
            $allowed = [
                ApplicationStatus::Submitted,
                ApplicationStatus::UnderReview,
                ApplicationStatus::AwaitingPayment,
            ];

            if (! in_array($application->status, $allowed, true)) {
                throw new ConflictHttpException('This application is not eligible for payment.');
            }

            return;
        }

        $allowedScholarship = [
            ApplicationStatus::Awarded,
            ApplicationStatus::AwaitingPayment,
        ];

        if (! in_array($application->status, $allowedScholarship, true)) {
            throw new ConflictHttpException('This scholarship application is not eligible for payment.');
        }

        if ($application->scholarship === null || $application->scholarship->percent >= 100) {
            throw new ConflictHttpException('Full scholarship awards do not require payment.');
        }
    }

    /**
     * Returns the campaign code to apply. The applicant's own scholarship code is accepted but returns null,
     * because the award's discount is already part of the fee.
     */
    private function resolvePromoCode(?string $promoCodeString, Application $application): ?PromoCode
    {
        if ($promoCodeString === null || trim($promoCodeString) === '') {
            return null;
        }

        $promoCode = PromoCode::query()->byCode($promoCodeString)->first();

        // A use held by this applicant's own unpaid attempt is freed before the new one is redeemed.
        $holdsUse = $promoCode !== null && Payment::query()
            ->where('application_id', $application->id)
            ->where('status', PaymentStatus::Pending->value)
            ->where('promo_code_id', $promoCode->id)
            ->exists();

        $usable = $promoCode !== null
            && $promoCode->isValidAt(CarbonImmutable::now('UTC'), checkLimit: ! $holdsUse)
            && (! $promoCode->isScholarship() || $promoCode->belongsToApplicant($application));

        if (! $usable) {
            throw ValidationException::withMessages([
                'promo_code' => ["That code isn't valid or has expired."],
            ]);
        }

        return $promoCode->isScholarship() ? null : $promoCode;
    }

    private function markInitializationFailed(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            /** @var Payment $locked */
            $locked = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending) {
                return;
            }

            $locked->update(['status' => PaymentStatus::Failed]);

            PaymentEvent::query()->create([
                'payment_id' => $locked->id,
                'event' => PaymentEventType::Failed,
                'from_status' => PaymentStatus::Pending->value,
                'to_status' => PaymentStatus::Failed->value,
                'metadata' => ['reason' => 'Gateway initialization failed'],
            ]);

            $reservations = SeatReservation::query()
                ->where('payment_id', $locked->id)
                ->where('status', SeatReservationStatus::Held)
                ->get();

            foreach ($reservations as $reservation) {
                $this->releaseSeat->handle($reservation);
            }
        });
    }
}
