<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

/**
 * Server-to-server verification result returned by a payment gateway.
 */
final readonly class GatewayVerificationResult
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public bool $verified,
        public string $status,
        public string $gatewayReference,
        public int $amountKobo,
        public string $currency,
        public ?CarbonImmutable $paidAt = null,
        public array $payload = [],
    ) {}
}
