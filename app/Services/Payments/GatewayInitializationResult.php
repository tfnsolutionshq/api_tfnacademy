<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * Result returned after initializing an online payment transaction with a gateway.
 */
final readonly class GatewayInitializationResult
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $gateway,
        public string $gatewayReference,
        public string $authorizationUrl,
        public ?string $accessCode = null,
        public array $payload = [],
    ) {}
}
