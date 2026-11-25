<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\HubBooking;
use App\Models\User;
use App\Notifications\HubBookingStatusNotification;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The shared mechanics of every booking status change: lock, apply, audit, then email the customer when asked.
 */
final class ChangeHubBooking
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  Closure(HubBooking): (array<string, mixed>|null)  $changes  the new attributes, or null when already done
     */
    public function handle(User $actor, HubBooking $booking, string $verb, Closure $changes, bool $notify = false): HubBooking
    {
        $changed = false;

        $booking = DB::transaction(function () use ($actor, $booking, $verb, $changes, &$changed): HubBooking {
            $booking = HubBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $attributes = $changes($booking);

            if ($attributes === null) {
                return $booking;
            }

            $from = $booking->status->value;
            $booking->forceFill($attributes)->save();
            $changed = true;

            $this->audit->record(
                actor: $actor,
                action: "hub.booking_{$verb}",
                target: $booking,
                metadata: ['reference' => $booking->reference, 'from' => $from, 'to' => $booking->status->value],
                text: ucfirst(str_replace('_', ' ', $verb))." hub booking {$booking->reference}",
            );

            return $booking;
        });

        if ($changed && $notify) {
            $booking->notify(new HubBookingStatusNotification($booking->load('space')));
        }

        return $booking;
    }
}
