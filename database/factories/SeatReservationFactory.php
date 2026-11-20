<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\SeatReservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeatReservation>
 */
class SeatReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cohort_id' => Cohort::factory(),
            'application_id' => Application::factory(),
            'payment_id' => Payment::factory(),
            'status' => SeatReservationStatus::Held,
            'expires_at' => now('UTC')->addMinutes(30),
            'converted_at' => null,
            'released_at' => null,
        ];
    }
}
