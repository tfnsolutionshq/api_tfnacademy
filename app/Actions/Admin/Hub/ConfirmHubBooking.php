<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ConfirmHubBooking
{
    public function __construct(
        private readonly ChangeHubBooking $change,
    ) {}

    public function handle(User $actor, HubBooking $booking): HubBooking
    {
        return $this->change->handle($actor, $booking, 'confirmed', static function (HubBooking $current) use ($actor): ?array {
            if (in_array($current->status, [HubBookingStatus::Confirmed, HubBookingStatus::Paid], true)) {
                return null;
            }

            if ($current->status !== HubBookingStatus::Requested) {
                throw new ConflictHttpException("A {$current->status->label()} booking cannot be confirmed.");
            }

            return [
                'status' => HubBookingStatus::Confirmed,
                'confirmed_at' => CarbonImmutable::now('UTC'),
                'confirmed_by' => $actor->id,
            ];
        }, notify: true);
    }
}
