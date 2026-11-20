<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Application;
use App\Models\Payment;

interface PaymentGateway
{
    public function name(): string;

    public function initialize(
        Payment $payment,
        Application $application,
        ?string $callbackUrl = null,
    ): GatewayInitializationResult;

    public function verify(string $gatewayReference): GatewayVerificationResult;

    public function validateWebhookSignature(string $rawBody, ?string $signature): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseWebhookEvent(array $payload): GatewayWebhookEvent;
}
