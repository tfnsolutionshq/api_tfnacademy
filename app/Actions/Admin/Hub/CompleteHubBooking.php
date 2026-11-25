<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class CompleteHubBooking
{
    public function __construct(
        private readonly ChangeHubBooking $change,
    ) {}

    public function handle(User $actor, HubBooking $booking): HubBooking
    {
        return $this->change->handle($actor, $booking, 'completed', static function (HubBooking $current): ?array {
            if ($current->status === HubBookingStatus::Completed) {
                return null;
            }

            if ($current->status !== HubBookingStatus::CheckedIn) {
                throw new ConflictHttpException('Only a checked-in booking can be completed.');
            }

            return ['status' => HubBookingStatus::Completed, 'completed_at' => CarbonImmutable::now('UTC')];
        });
    }
}
