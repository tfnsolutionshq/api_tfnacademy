<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Records money received for a booking (the stored total). Recording twice does nothing. A request or confirmed
 * booking becomes `paid`; a later one keeps its status.
 */
final class MarkHubBookingPaid
{
    public function __construct(
        private readonly ChangeHubBooking $change,
    ) {}

    public function handle(User $actor, HubBooking $booking, string $method): HubBooking
    {
        $wasRequest = $booking->status === HubBookingStatus::Requested;

        return $this->change->handle($actor, $booking, 'paid', static function (HubBooking $current) use ($actor, $method): ?array {
            if ($current->paid_at !== null) {
                return null;
            }

            if ($current->status === HubBookingStatus::Cancelled) {
                throw new ConflictHttpException('A cancelled booking cannot be paid.');
            }

            $now = CarbonImmutable::now('UTC');
            $payment = ['paid_at' => $now, 'payment_method' => $method, 'paid_by' => $actor->id];

            if (in_array($current->status, [HubBookingStatus::Requested, HubBookingStatus::Confirmed], true)) {
                $payment['status'] = HubBookingStatus::Paid;
                $payment['confirmed_at'] = $current->confirmed_at ?? $now;
                $payment['confirmed_by'] = $current->confirmed_by ?? $actor->id;
            }

            return $payment;
        }, notify: $wasRequest);
    }
}
