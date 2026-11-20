<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HubBookingStatus;
use App\Enums\HubPlan;
use App\Models\HubBooking;
use App\Models\HubSpace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HubBooking>
 */
class HubBookingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = CarbonImmutable::now('Africa/Lagos')->addDays(2)->format('Y-m-d');

        return [
            'reference' => 'HUB-'.fake()->unique()->numerify('#####'),
            'space_id' => HubSpace::factory(),
            'plan' => HubPlan::Daily,
            'units' => 1,
            'guests' => 1,
            'seats' => 1,
            'start_date' => $startDate,
            'start_time' => '09:00',
            'end_date' => $startDate,
            'end_time' => '18:00',
            'unit_price_kobo' => 5_000_000,
            'total_kobo' => 5_000_000,
            'currency' => 'NGN',
            'status' => HubBookingStatus::Requested,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+2348031234567',
            'notes' => null,
            'consent_at' => null,
            'consent_version' => null,
            'consent_ip' => null,
            'confirmed_at' => null,
            'confirmed_by' => null,
            'cancelled_at' => null,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => [
            'status' => HubBookingStatus::Confirmed,
            'confirmed_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => HubBookingStatus::Cancelled,
            'cancelled_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => HubBookingStatus::Completed,
            'confirmed_at' => CarbonImmutable::now('UTC')->subDay(),
        ]);
    }
}
