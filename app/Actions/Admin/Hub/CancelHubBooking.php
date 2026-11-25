<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Declines a request or cancels a booking, only before check-in. A paid one is then flagged refund due.
 */
final class CancelHubBooking
{
    public function __construct(
        private readonly ChangeHubBooking $change,
    ) {}

    public function handle(User $actor, HubBooking $booking, string $reason): HubBooking
    {
        return $this->change->handle($actor, $booking, 'cancelled', static function (HubBooking $current) use ($reason): ?array {
            if ($current->status === HubBookingStatus::Cancelled) {
                return null;
            }

            if ($current->checked_in_at !== null || $current->status === HubBookingStatus::Completed) {
                throw new ConflictHttpException('A booking cannot be cancelled after check-in.');
            }

            return [
                'status' => HubBookingStatus::Cancelled,
                'cancelled_at' => CarbonImmutable::now('UTC'),
                'cancel_reason' => $reason,
            ];
        }, notify: true);
    }
}
