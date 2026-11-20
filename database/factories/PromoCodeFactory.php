<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PromoCodeType;
use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromoCode>
 */
class PromoCodeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PROMO###??')),
            'type' => PromoCodeType::Percent,
            'value' => 10,
            'label' => '10% discount',
            'starts_at' => null,
            'expires_at' => null,
            'max_redemptions' => null,
            'redemptions_count' => 0,
            'is_active' => true,
        ];
    }

    public function flat(int $kobo = 500_000): static
    {
        return $this->state(fn (): array => [
            'type' => PromoCodeType::Flat,
            'value' => $kobo,
            'label' => 'Flat discount',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'expires_at' => now('UTC')->subDay(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
