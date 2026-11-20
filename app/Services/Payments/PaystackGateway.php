<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Application;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paystack REST API payment gateway adapter.
 * Credentials are read exclusively from config/tfn.php (.env).
 */
final class PaystackGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'paystack';
    }

    public function initialize(
        Payment $payment,
        Application $application,
        ?string $callbackUrl = null,
    ): GatewayInitializationResult {
        $payload = [
            'email' => $application->email,
            'amount' => $payment->amount_due_kobo,
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'metadata' => [
                'payment_reference' => $payment->reference,
                'application_reference' => $application->reference,
            ],
        ];

        $resolvedCallback = ($callbackUrl !== null && trim($callbackUrl) !== '')
            ? trim($callbackUrl)
            : (is_string(config('tfn.paystack.callback_url')) ? trim((string) config('tfn.paystack.callback_url')) : '');

        if ($resolvedCallback !== '') {
            $payload['callback_url'] = $resolvedCallback;
        }

        $response = $this->client()->post('/transaction/initialize', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to initialize Paystack transaction.');
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];
        if (($body['status'] ?? false) !== true || ! is_array($body['data'] ?? null)) {
            throw new RuntimeException('Paystack rejected transaction initialization.');
        }

        /** @var array<string, mixed> $data */
        $data = $body['data'];
        $authorizationUrl = (string) ($data['authorization_url'] ?? '');
        $gatewayReference = (string) ($data['reference'] ?? $payment->reference);

        if ($authorizationUrl === '') {
            throw new RuntimeException('Paystack did not return an authorization URL.');
        }

        return new GatewayInitializationResult(
            gateway: $this->name(),
            gatewayReference: $gatewayReference,
            authorizationUrl: $authorizationUrl,
            accessCode: isset($data['access_code']) ? (string) $data['access_code'] : null,
            payload: $body,
        );
    }

    public function verify(string $gatewayReference): GatewayVerificationResult
    {
        $response = $this->client()->get('/transaction/verify/'.urlencode($gatewayReference));

        if (! $response->successful()) {
            throw new RuntimeException('Unable to verify Paystack transaction.');
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];
        if (($body['status'] ?? false) !== true || ! is_array($body['data'] ?? null)) {
            throw new RuntimeException('Paystack returned an invalid verification payload.');
        }

        /** @var array<string, mixed> $data */
        $data = $body['data'];
        $status = strtolower((string) ($data['status'] ?? 'failed'));
        $paidAtRaw = $data['paid_at'] ?? null;

        return new GatewayVerificationResult(
            verified: $status === 'success',
            status: $status,
            gatewayReference: (string) ($data['reference'] ?? $gatewayReference),
            amountKobo: (int) ($data['amount'] ?? 0),
            currency: strtoupper((string) ($data['currency'] ?? 'NGN')),
            paidAt: is_string($paidAtRaw) && $paidAtRaw !== ''
                ? CarbonImmutable::parse($paidAtRaw)->utc()
                : null,
            payload: $body,
        );
    }

    public function validateWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! is_string($signature) || trim($signature) === '') {
            return false;
        }

        $secret = $this->webhookSecret();
        if ($secret === '') {
            return false;
        }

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

    private function client(): PendingRequest
    {
        $secretKey = (string) (config('tfn.paystack.secret_key') ?? '');
        if ($secretKey === '') {
            throw new RuntimeException('Paystack secret key is not configured.');
        }

        $baseUrl = rtrim((string) config('tfn.paystack.base_url', 'https://api.paystack.co'), '/');

        return Http::withToken($secretKey)
            ->baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    private function webhookSecret(): string
    {
        $webhookSecret = (string) (config('tfn.paystack.webhook_secret') ?? '');

        if ($webhookSecret !== '') {
            return $webhookSecret;
        }

        return (string) (config('tfn.paystack.secret_key') ?? '');
    }
}
