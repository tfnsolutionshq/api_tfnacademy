<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Application;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\PromoRedemption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromoRedemption>
 */
class PromoRedemptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'promo_code_id' => PromoCode::factory(),
            'payment_id' => Payment::factory(),
            'application_id' => Application::factory(),
            'discount_kobo' => 1_500_000,
            'redeemed_at' => now('UTC'),
        ];
    }
}
