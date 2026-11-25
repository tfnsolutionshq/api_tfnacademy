<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class CheckInHubBooking
{
    public function __construct(
        private readonly ChangeHubBooking $change,
    ) {}

    public function handle(User $actor, HubBooking $booking): HubBooking
    {
        return $this->change->handle($actor, $booking, 'checked_in', static function (HubBooking $current): ?array {
            if ($current->status === HubBookingStatus::CheckedIn) {
                return null;
            }

            if (! in_array($current->status, [HubBookingStatus::Confirmed, HubBookingStatus::Paid], true)) {
                throw new ConflictHttpException('Only a confirmed or paid booking can be checked in.');
            }

            $today = CarbonImmutable::now((string) config('tfn.display_timezone', 'Africa/Lagos'))->format('Y-m-d');

            if ($today < $current->start_date->format('Y-m-d') || $today > $current->end_date->format('Y-m-d')) {
                throw new ConflictHttpException('Check-in is only possible on the booked dates.');
            }

            return ['status' => HubBookingStatus::CheckedIn, 'checked_in_at' => CarbonImmutable::now('UTC')];
        });
    }
}
