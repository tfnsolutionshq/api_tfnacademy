<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Hub\CalculateHubBooking;
use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Models\User;
use App\Notifications\HubBookingStatusNotification;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A booking made by staff (walk-in or phone). Same calculation and overlap rules as the website; a time earlier
 * today is allowed. Confirmed at once unless left as a request.
 */
final class CreateAdminHubBooking
{
    public function __construct(
        private readonly CalculateHubBooking $calculate,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data): HubBooking
    {
        $confirm = (string) ($data['status'] ?? HubBookingStatus::Confirmed->value) === HubBookingStatus::Confirmed->value;

        $booking = DB::transaction(function () use ($actor, $data, $confirm): HubBooking {
            // Locking the space serialises competing bookings for it.
            $space = HubSpace::query()->active()->with('prices')
                ->where('slug', (string) $data['space'])
                ->lockForUpdate()
                ->firstOrFail();

            $quote = $this->calculate->handle($data, $space, walkIn: true);

            $this->calculate->assertAvailable(
                space: $space,
                startDate: $quote['start_date'],
                startTime: $quote['start_time'],
                endDate: $quote['end_date'],
                endTime: $quote['end_time'],
                requestedSeats: $quote['seats'],
            );

            $booking = new HubBooking;
            $booking->forceFill([
                'reference' => ReferenceGenerator::generate(
                    'HUB',
                    static fn (string $candidate): bool => HubBooking::withTrashed()->where('reference', $candidate)->exists(),
                ),
                'space_id' => $space->id,
                'plan' => $quote['plan'],
                'units' => $quote['units'],
                'guests' => $quote['guests'],
                'seats' => $quote['seats'],
                'start_date' => $quote['start_date'],
                'start_time' => $quote['start_time'],
                'end_date' => $quote['end_date'],
                'end_time' => $quote['end_time'],
                'unit_price_kobo' => $quote['unit_price']->kobo(),
                'total_kobo' => $quote['total']->kobo(),
                'currency' => $quote['currency'],
                'status' => $confirm ? HubBookingStatus::Confirmed : HubBookingStatus::Requested,
                'name' => trim((string) $data['name']),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'phone' => trim((string) $data['phone']),
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'confirmed_at' => $confirm ? CarbonImmutable::now('UTC') : null,
                'confirmed_by' => $confirm ? $actor->id : null,
                'created_by' => $actor->id,
            ])->save();

            $this->audit->record(
                actor: $actor,
                action: 'hub.booking_created',
                target: $booking,
                metadata: ['reference' => $booking->reference, 'total_kobo' => $booking->total_kobo],
                text: "Booked {$space->name} for {$booking->name} ({$booking->reference})",
            );

            return $booking;
        });

        if ($confirm) {
            $booking->notify(new HubBookingStatusNotification($booking->load('space')));
        }

        return $booking;
    }
}
