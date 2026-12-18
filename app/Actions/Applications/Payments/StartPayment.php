<?php

declare(strict_types=1);

namespace App\Actions\Applications\Payments;

use App\Actions\Applications\Tracker\TrackerRules;
use App\Actions\Audit\RecordAuditLog;
use App\Actions\Payments\CalculateFee;
use App\Actions\Payments\InitiatePayment;
use App\Enums\ApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\ApplicationCode;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Starts a payment, or declares cash, for an application the caller has already been matched to. The amount is
 * always worked out here from the fee and the saved code. A repeat returns the attempt that already exists.
 */
final class StartPayment
{
    public function __construct(
        private readonly InitiatePayment $initiate,
        private readonly DeclareCash $declareCash,
        private readonly CalculateFee $calculateFee,
        private readonly RecordAuditLog $audit,
    ) {}

    /**
     * @return array{payment: Payment, authorization_url: string|null, created: bool}
     */
    public function handle(
        Application $application,
        PaymentMethod $method,
        ?string $callbackUrl = null,
        ?User $actor = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): array {
        // Not a database transaction: an online start calls the gateway, which must not happen under a row lock.
        try {
            return Cache::lock("start-payment:{$application->id}", 30)->block(10, function () use ($application, $method, $callbackUrl, $actor, $ip, $userAgent): array {
                $result = $this->start($application->refresh(), $method, $callbackUrl);

                if ($result['created']) {
                    $this->audit->handle(
                        $actor,
                        $method === PaymentMethod::Cash ? 'payment.cash_declared' : 'payment.initiated',
                        $result['payment'],
                        ['reference' => $result['payment']->reference, 'method' => $method->value, 'amount_due_kobo' => $result['payment']->amount_due_kobo],
                        $ip,
                        $userAgent,
                    );
                }

                return $result;
            });
        } catch (LockTimeoutException) {
            throw new ConflictHttpException('A payment is already being started. Please try again.');
        }
    }

    /**
     * @return array{payment: Payment, authorization_url: string|null, created: bool}
     */
    private function start(Application $application, PaymentMethod $method, ?string $callbackUrl): array
    {
        if (in_array($application->status, [ApplicationStatus::Paid, ApplicationStatus::Enrolled], true)
            || Payment::query()->where('application_id', $application->id)->where('status', PaymentStatus::Paid->value)->exists()) {
            throw new ConflictHttpException('This application has already been paid.');
        }

        if (! TrackerRules::canPay($application)) {
            throw new ConflictHttpException('This application is not eligible for payment.');
        }

        $claimed = Payment::query()->where('application_id', $application->id)
            ->where('status', PaymentStatus::AwaitingVerification->value)->latest()->first();

        if ($claimed !== null) {
            if ($claimed->method === $method) {
                return $this->existing($claimed);
            }

            throw new ConflictHttpException('A payment is already awaiting confirmation for this application.');
        }

        $code = ApplicationCode::query()->with('promoCode')->where('application_id', $application->id)->first()?->promoCode;
        $due = $this->amountDue($application, $code);

        if ($due <= 0) {
            throw new ConflictHttpException('There is nothing to pay. Please contact admissions.');
        }

        if ($method === PaymentMethod::Cash) {
            return ['payment' => $this->declareCash->handle($application, $code), 'authorization_url' => null, 'created' => true];
        }

        $live = Payment::query()->where('application_id', $application->id)
            ->where('method', $method->value)
            ->where('status', PaymentStatus::Pending->value)
            ->latest()->first();

        if ($live !== null && ! $live->isWindowExpired() && $live->promo_code_id === $code?->id && $live->amount_due_kobo === $due) {
            $url = $method === PaymentMethod::Online ? Cache::get("payment-url:{$live->id}") : null;

            // Without its checkout link an online attempt is useless, so a new one replaces it.
            if ($method !== PaymentMethod::Online || is_string($url)) {
                return $this->existing($live, is_string($url) ? $url : null);
            }
        }

        $result = $this->initiate->handle($application->reference, $method, $code?->code, $callbackUrl);

        if ($result['authorization_url'] !== null) {
            Cache::put("payment-url:{$result['payment']->id}", $result['authorization_url'], $result['payment']->expires_at);
        }

        return [...$result, 'created' => true];
    }

    /** A scholarship code adds nothing: its discount is already part of the fee. */
    private function amountDue(Application $application, ?PromoCode $code): int
    {
        $application->loadMissing(['programme.openCohort', 'cohort', 'scholarship']);

        if ($application->cohort === null && $application->programme?->openCohort !== null) {
            $application = (clone $application)->setRelation('cohort', $application->programme->openCohort);
        }

        return $this->calculateFee->handle($application, $code?->isScholarship() ? null : $code)['amount_due']->kobo();
    }

    /**
     * @return array{payment: Payment, authorization_url: string|null, created: bool}
     */
    private function existing(Payment $payment, ?string $url = null): array
    {
        return ['payment' => $payment, 'authorization_url' => $url, 'created' => false];
    }
}
