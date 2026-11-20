<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

/**
 * Normalized webhook payload extracted by a payment gateway adapter.
 */
final readonly class GatewayWebhookEvent
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public string $eventId,
        public string $eventType,
        public ?string $gatewayReference,
        public ?string $paymentReference,
        public ?int $amountKobo,
        public ?string $currency,
        public ?CarbonImmutable $paidAt = null,
        public array $rawPayload = [],
    ) {}
}
