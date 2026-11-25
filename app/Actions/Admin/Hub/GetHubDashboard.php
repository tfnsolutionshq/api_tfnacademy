<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Support\HubHours;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Today at the hub, computed from bookings.
 *
 * - A booking's hours today run from its start time (on its first day, else opening) to its end time (on its last
 *   day, else closing).
 * - Now: `occupied` when someone is checked in, `reserved` for a confirmed or paid booking, otherwise `vacant`.
 * - Occupancy: booked hours (seat-hours for per-seat spaces) / open hours. Requests and cancellations do not count.
 * - 7-day revenue: bookings paid today or in the previous 6 days, excluding cancelled ones.
 */
final class GetHubDashboard
{
    private const BOOKED = [
        HubBookingStatus::Confirmed, HubBookingStatus::Paid, HubBookingStatus::CheckedIn, HubBookingStatus::Completed,
    ];

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $timezone = (string) config('tfn.display_timezone', 'Africa/Lagos');
        $now = CarbonImmutable::now($timezone);
        $today = $now->format('Y-m-d');
        $hours = HubHours::current();
        $open = HubHours::minutes($hours['opening_time']);
        $close = HubHours::minutes($hours['closing_time']);
        $nowMinutes = $now->hour * 60 + $now->minute;

        $bookings = HubBooking::query()
            ->with('space')
            ->where('status', '!=', HubBookingStatus::Cancelled->value)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderBy('start_time')
            ->get();

        $window = static fn (HubBooking $b): array => [
            $b->start_date->format('Y-m-d') === $today ? HubHours::minutes($b->start_time) : $open,
            $b->end_date->format('Y-m-d') === $today ? HubHours::minutes($b->end_time) : $close,
        ];

        $spaces = HubSpace::query()->active()->orderBy('sort_order')->get()->map(
            function (HubSpace $space) use ($bookings, $window, $open, $close, $nowMinutes): array {
                $own = $bookings->where('space_id', $space->id);
                $current = $own->filter(function (HubBooking $b) use ($window, $nowMinutes): bool {
                    [$from, $to] = $window($b);

                    return $nowMinutes >= $from && $nowMinutes < $to
                        && in_array($b->status, [HubBookingStatus::Confirmed, HubBookingStatus::Paid, HubBookingStatus::CheckedIn], true);
                });

                $units = $space->price_per_seat ? $space->capacity : 1;
                $booked = $own->filter(static fn (HubBooking $b): bool => in_array($b->status, self::BOOKED, true))
                    ->sum(static function (HubBooking $b) use ($window, $open, $close, $space): int {
                        [$from, $to] = $window($b);

                        return max(0, min($to, $close) - max($from, $open)) * ($space->price_per_seat ? $b->seats : 1);
                    });

                return [
                    'id' => $space->id,
                    'slug' => $space->slug,
                    'name' => $space->name,
                    'capacity' => $space->capacity,
                    'state' => match (true) {
                        $current->contains(static fn (HubBooking $b): bool => $b->status === HubBookingStatus::CheckedIn) => 'occupied',
                        $current->isNotEmpty() => 'reserved',
                        default => 'vacant',
                    },
                    'seats_in_use' => $space->price_per_seat ? (int) $current->sum('seats') : null,
                    'occupancy_percent' => round(min(100, $booked * 100 / max(1, ($close - $open) * $units)), 1),
                ];
            },
        )->values();

        return [
            'date' => $today,
            ...$hours,
            'spaces' => $spaces->all(),
            'occupancy_percent' => round((float) ($spaces->avg('occupancy_percent') ?? 0), 1),
            'schedule' => $this->schedule($bookings),
            'revenue_7_days' => $this->revenue($now),
        ];
    }

    /**
     * @param  Collection<int, HubBooking>  $bookings
     * @return list<array<string, mixed>>
     */
    private function schedule(Collection $bookings): array
    {
        return array_values($bookings->map(static fn (HubBooking $b): array => [
            'id' => $b->id,
            'reference' => $b->reference,
            'name' => $b->name,
            'space' => $b->space->name,
            'plan' => $b->plan->value,
            'start_date' => $b->start_date->format('Y-m-d'),
            'start_time' => $b->start_time,
            'end_date' => $b->end_date->format('Y-m-d'),
            'end_time' => $b->end_time,
            'seats' => $b->seats,
            'status' => $b->status->value,
        ])->all());
    }

    /**
     * @return array{amount_kobo: int, amount: string}
     */
    private function revenue(CarbonImmutable $now): array
    {
        $kobo = (int) HubBooking::query()
            ->where('status', '!=', HubBookingStatus::Cancelled->value)
            ->where('paid_at', '>=', $now->subDays(6)->startOfDay()->utc())
            ->sum('total_kobo');

        return ['amount_kobo' => $kobo, 'amount' => Money::fromKobo($kobo)->nairaString()];
    }
}
