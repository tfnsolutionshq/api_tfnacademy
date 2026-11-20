<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Application;
use App\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * Deterministic in-memory gateway adapter for local development and automated tests.
 */
final class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function initialize(
        Payment $payment,
        Application $application,
        ?string $callbackUrl = null,
    ): GatewayInitializationResult {
        $gatewayReference = 'FAKE-'.$payment->reference;

        return new GatewayInitializationResult(
            gateway: $this->name(),
            gatewayReference: $gatewayReference,
            authorizationUrl: 'https://checkout.tfn-fake.test/pay/'.urlencode($gatewayReference),
            accessCode: 'fake_access_'.strtolower($payment->reference),
            payload: [
                'simulated' => true,
                'payment_reference' => $payment->reference,
                'application_reference' => $application->reference,
                'amount_kobo' => $payment->amount_due_kobo,
                'currency' => $payment->currency,
                'callback_url' => $callbackUrl,
            ],
        );
    }

    public function verify(string $gatewayReference): GatewayVerificationResult
    {
        return new GatewayVerificationResult(
            verified: true,
            status: 'success',
            gatewayReference: $gatewayReference,
            amountKobo: 0,
            currency: (string) config('tfn.currency', 'NGN'),
            paidAt: CarbonImmutable::now('UTC'),
            payload: ['simulated' => true, 'reference' => $gatewayReference],
        );
    }

    public function validateWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! is_string($signature) || trim($signature) === '') {
            return false;
        }

        $secret = (string) (config('tfn.paystack.webhook_secret')
            ?: config('tfn.paystack.secret_key')
            ?: 'fake_webhook_secret');

        $expected = hash_hmac('sha512', $rawBody, $secret);

        return hash_equals($expected, strtolower(trim($signature)));
    }

    public function parseWebhookEvent(array $payload): GatewayWebhookEvent
    {
        $eventType = (string) ($payload['event'] ?? '');
        /** @var array<string, mixed> $data */
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        /** @var array<string, mixed> $metadata */
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        $rawId = $data['id'] ?? $payload['id'] ?? null;
        $gatewayReference = isset($data['reference']) ? (string) $data['reference'] : null;

        $eventId = $rawId !== null && (string) $rawId !== ''
            ? (string) $rawId
            : ($eventType !== '' && $gatewayReference !== null ? "{$eventType}:{$gatewayReference}" : '');

        $paidAtRaw = $data['paid_at'] ?? null;

        return new GatewayWebhookEvent(
            eventId: $eventId,
            eventType: $eventType,
            gatewayReference: $gatewayReference,
            paymentReference: isset($metadata['payment_reference'])
                ? (string) $metadata['payment_reference']
                : $gatewayReference,
            amountKobo: isset($data['amount']) ? (int) $data['amount'] : null,
            currency: isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            paidAt: is_string($paidAtRaw) && $paidAtRaw !== ''
                ? CarbonImmutable::parse($paidAtRaw)->utc()
                : null,
            rawPayload: $payload,
        );
    }
}
