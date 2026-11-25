<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Payments\GatewayVerificationResult;
use App\Services\Payments\PaymentGateway;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Server-to-server confirmation of an online payment, for the checkout to call after the gateway redirect.
 * The gateway's answer decides; nothing the client sends can mark a payment as paid.
 */
final class VerifyOnlinePayment
{
    public function __construct(
        private readonly LookupPaymentStatus $lookup,
        private readonly PaymentGateway $gateway,
        private readonly MarkPaymentPaid $markPaid,
    ) {}

    public function handle(string $reference, ?string $email, ?string $token): Payment
    {
        $payment = $this->lookup->handle($reference, $email, $token);

        if ($payment->method !== PaymentMethod::Online) {
            throw new ConflictHttpException('Only online payments can be verified with the gateway.');
        }

        if (in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
            return $payment;
        }

        if ($payment->gateway_reference === null) {
            throw new ConflictHttpException('This payment never reached the gateway. Please start a new payment.');
        }

        try {
            $result = $this->gateway->verify($payment->gateway_reference);
        } catch (RuntimeException $e) {
            report($e);

            throw new HttpException(502, 'We could not check this payment right now. Please try again shortly.');
        }

        $problem = $this->problemWith($payment, $result);

        if ($problem !== null) {
            $this->recordAttempt($payment, $result, $problem);

            return $payment;
        }

        // Idempotent under a row lock, so a webhook arriving at the same moment is harmless.
        $this->markPaid->handle(
            payment: $payment,
            gatewayPayload: $result->payload,
            paidAt: $result->paidAt,
        );

        return $payment->refresh()->load(['application.programme', 'application.cohort', 'promoCode']);
    }

    private function problemWith(Payment $payment, GatewayVerificationResult $result): ?string
    {
        return match (true) {
            ! $result->verified => 'not_successful',
            $result->amountKobo < $payment->amount_due_kobo => 'amount_mismatch',
            strtoupper($result->currency) !== strtoupper($payment->currency) => 'currency_mismatch',
            default => null,
        };
    }

    /**
     * Stored once per payment and outcome, so a polling client cannot fill the history.
     */
    private function recordAttempt(Payment $payment, GatewayVerificationResult $result, string $problem): void
    {
        $key = substr("verify:{$problem}:{$result->status}:{$payment->id}", 0, 120);

        if (PaymentEvent::query()->where('gateway_event_id', $key)->exists()) {
            return;
        }

        PaymentEvent::query()->create([
            'payment_id' => $payment->id,
            'event' => PaymentEventType::WebhookReceived,
            'from_status' => $payment->status->value,
            'to_status' => $payment->status->value,
            'gateway_event_id' => $key,
            'metadata' => [
                'source' => 'verify',
                'gateway_status' => $result->status,
                'amount_kobo' => $result->amountKobo,
                // An unfinished or declined charge is normal; a wrong amount needs a person.
                'needs_review' => $problem === 'not_successful' ? null : $problem,
            ],
        ]);
    }
}
