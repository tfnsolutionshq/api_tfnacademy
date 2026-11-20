<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentEventType;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentEvent>
 */
class PaymentEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'event' => PaymentEventType::Initiated,
            'from_status' => null,
            'to_status' => PaymentStatus::Pending->value,
            'gateway_event_id' => null,
            'actor_id' => null,
            'metadata' => null,
        ];
    }
}
