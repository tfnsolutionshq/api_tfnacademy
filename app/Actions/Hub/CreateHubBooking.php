<?php

declare(strict_types=1);

namespace App\Actions\Hub;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Notifications\HubBookingConfirmationNotification;
use App\Notifications\InternalHubBookingAlertNotification;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Validates and creates a requested TFN Hub booking inside a locked transaction,
 * then dispatches queued notifications to the requester and hub team.
 */
final class CreateHubBooking
{
    public function __construct(
        private readonly CalculateHubBooking $calculateHubBooking,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?string $ipAddress = null): HubBooking
    {
        $spaceSlug = is_string($data['space'] ?? null) ? strtolower(trim($data['space'])) : '';

        $booking = DB::transaction(function () use ($data, $spaceSlug, $ipAddress): HubBooking {
            $lockedSpace = HubSpace::query()
                ->active()
                ->with(['prices'])
                ->where('slug', $spaceSlug)
                ->lockForUpdate()
                ->first();

            if ($lockedSpace === null) {
                throw ValidationException::withMessages([
                    'space' => ['Choose an available hub space.'],
                ]);
            }

            $calculated = $this->calculateHubBooking->handle($data, $lockedSpace);

            $this->calculateHubBooking->assertAvailable(
                space: $lockedSpace,
                startDate: $calculated['start_date'],
                startTime: $calculated['start_time'],
                endDate: $calculated['end_date'],
                endTime: $calculated['end_time'],
                requestedSeats: $calculated['seats'],
            );

            $reference = ReferenceGenerator::generate(
                'HUB',
                static fn (string $candidate): bool => HubBooking::withTrashed()
                    ->where('reference', $candidate)
                    ->exists(),
            );

            $hasConsent = filter_var($data['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $now = CarbonImmutable::now('UTC');

            return HubBooking::query()->create([
                'reference' => $reference,
                'space_id' => $lockedSpace->id,
                'plan' => $calculated['plan'],
                'units' => $calculated['units'],
                'guests' => $calculated['guests'],
                'seats' => $calculated['seats'],
                'start_date' => $calculated['start_date'],
                'start_time' => $calculated['start_time'],
                'end_date' => $calculated['end_date'],
                'end_time' => $calculated['end_time'],
                'unit_price_kobo' => $calculated['unit_price']->kobo(),
                'total_kobo' => $calculated['total']->kobo(),
                'currency' => $calculated['currency'],
                'status' => HubBookingStatus::Requested,
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => trim((string) $data['phone']),
                'notes' => isset($data['notes']) && is_string($data['notes']) && trim($data['notes']) !== ''
                    ? trim($data['notes'])
                    : null,
                'consent_at' => $hasConsent ? $now : null,
                'consent_version' => $hasConsent ? (string) config('tfn.consent_version', 'v1') : null,
                'consent_ip' => $hasConsent ? $ipAddress : null,
            ]);
        });

        $booking->load('space');

        $booking->notify(new HubBookingConfirmationNotification($booking));

        $mailbox = trim((string) config('tfn.mailboxes.hub', ''));
        if ($mailbox !== '') {
            Notification::route('mail', $mailbox)
                ->notify(new InternalHubBookingAlertNotification($booking));
        }

        return $booking;
    }
}
