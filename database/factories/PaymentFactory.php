<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'PAY-'.fake()->unique()->numerify('######'),
            'application_id' => Application::factory(),
            'method' => PaymentMethod::Online,
            'status' => PaymentStatus::Pending,
            'fee_kobo' => 15_000_000,
            'discount_kobo' => 0,
            'amount_due_kobo' => 15_000_000,
            'promo_code_id' => null,
            'currency' => 'NGN',
            'narration' => null,
            'expires_at' => null,
            'paid_at' => null,
            'gateway' => 'fake',
            'gateway_reference' => 'GW-'.fake()->unique()->numerify('########'),
            'gateway_payload' => null,
            'receipt_path' => null,
            'confirmed_by' => null,
        ];
    }

    public function transfer(): static
    {
        return $this->state(fn (): array => [
            'method' => PaymentMethod::Transfer,
            'narration' => 'TFN-'.fake()->unique()->numerify('#####'),
            'expires_at' => now('UTC')->addMinutes(30),
            'gateway' => null,
            'gateway_reference' => null,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentStatus::Paid,
            'paid_at' => now('UTC'),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'method' => PaymentMethod::Transfer,
            'status' => PaymentStatus::Expired,
            'narration' => 'TFN-'.fake()->unique()->numerify('#####'),
            'expires_at' => now('UTC')->subMinutes(5),
            'gateway' => null,
            'gateway_reference' => null,
        ]);
    }
}
