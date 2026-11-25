<?php

declare(strict_types=1);

namespace App\Actions\Hub;

use App\Enums\HubBookingStatus;
use App\Enums\HubPlan;
use App\Models\HubBooking;
use App\Models\HubPlanConfig;
use App\Models\HubPrice;
use App\Models\HubSpace;
use App\Support\HubHours;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Validates TFN Hub booking parameters, computes end date/time, seats, and total fee in kobo,
 * and checks overlapping booking capacity against rules.md section 11.
 */
final class CalculateHubBooking
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *   space: HubSpace,
     *   plan: HubPlan,
     *   units: int,
     *   guests: int,
     *   seats: int,
     *   start_date: string,
     *   start_time: string,
     *   end_date: string,
     *   end_time: string,
     *   unit_price: Money,
     *   total: Money,
     *   currency: string
     * }
     *
     * @throws ValidationException
     */
    public function handle(array $input, ?HubSpace $lockedSpace = null, bool $walkIn = false): array
    {
        $space = $lockedSpace ?? $this->resolveSpace($input['space'] ?? null);
        if ($space === null) {
            throw ValidationException::withMessages([
                'space' => ['Choose an available hub space.'],
            ]);
        }

        $plan = $this->resolvePlan($input['plan'] ?? null);
        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan' => ['Choose a valid booking plan (hourly, daily, monthly, or annual).'],
            ]);
        }

        $errors = [];

        $price = $space->priceForPlan($plan);
        if (! $price instanceof HubPrice) {
            $errors['plan'] = [
                $plan === HubPlan::Hourly && $space->price_per_seat
                    ? 'Hourly bookings are not available for Flexi working desk.'
                    : "The {$plan->label()} plan is not available for {$space->name}.",
            ];
        }

        $units = is_numeric($input['units'] ?? null) ? (int) $input['units'] : 0;
        $maxUnits = HubPlanConfig::maxUnitsFor($plan);
        if ($units < 1 || $units > $maxUnits) {
            $errors['units'] = [
                "Duration for the {$plan->label()} plan must be between 1 and {$maxUnits}.",
            ];
        }

        $guests = is_numeric($input['guests'] ?? null) ? (int) $input['guests'] : 0;
        if ($guests < 1 || $guests > $space->capacity) {
            $errors['guests'] = [
                "Guests must be between 1 and {$space->capacity} for {$space->name}.",
            ];
        }

        $timezone = (string) config('tfn.display_timezone', 'Africa/Lagos');
        $rawStartDate = is_string($input['start_date'] ?? null) ? trim($input['start_date']) : '';
        $startDate = $this->parseStrictDate($rawStartDate, $timezone);
        $today = CarbonImmutable::now($timezone)->startOfDay();

        if ($startDate === null) {
            $errors['start_date'] = ['Enter a valid start date in YYYY-MM-DD format.'];
        } elseif ($startDate->lt($today)) {
            $errors['start_date'] = ['Start date cannot be in the past.'];
        }

        $hours = HubHours::current();
        $closingTimeStr = $hours['closing_time'];
        $closingMinutes = $this->timeToMinutes($closingTimeStr);
        $openingMinutes = $this->timeToMinutes($hours['opening_time']);
        $now = CarbonImmutable::now($timezone);

        $rawStartTime = is_string($input['start_time'] ?? null) ? trim($input['start_time']) : '';
        $startMinutes = $this->parseTimeMinutes($rawStartTime);
        $endTimeStr = $closingTimeStr;

        if ($startMinutes === null) {
            $errors['start_time'] = ['Enter a valid start time in HH:MM format.'];
        } elseif ($startMinutes < $openingMinutes) {
            $errors['start_time'] = ["The hub opens at {$hours['opening_time']}."];
        } elseif (! $walkIn && $startDate !== null && $startDate->equalTo($today) && $startMinutes < ($now->hour * 60) + $now->minute) {
            // Staff may record a walk-in that already started; the website may not.
            $errors['start_time'] = ['That time has already passed today.'];
        } elseif ($plan === HubPlan::Hourly) {
            if ($startMinutes >= $closingMinutes) {
                $errors['start_time'] = ["Start time must be before {$closingTimeStr}."];
            } elseif (! isset($errors['units'])) {
                $endMinutes = $startMinutes + ($units * 60);
                if ($endMinutes > $closingMinutes) {
                    $errors['start_time'] = ["Hourly bookings must end by {$closingTimeStr}."];
                } else {
                    $endTimeStr = sprintf('%02d:%02d', intdiv($endMinutes, 60), $endMinutes % 60);
                }
            }
        } elseif ($startMinutes >= $closingMinutes) {
            $errors['start_time'] = ["Start time must be before {$closingTimeStr}."];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var HubPrice $price */
        /** @var CarbonImmutable $startDate */
        $endDate = $this->computeEndDate($startDate, $plan, $units);
        $seats = $space->price_per_seat ? $guests : 1;

        $unitPrice = $price->money();
        $total = $unitPrice->multiply($units)->multiply($seats);

        return [
            'space' => $space,
            'plan' => $plan,
            'units' => $units,
            'guests' => $guests,
            'seats' => $seats,
            'start_date' => $startDate->format('Y-m-d'),
            'start_time' => $rawStartTime,
            'end_date' => $endDate->format('Y-m-d'),
            'end_time' => $endTimeStr,
            'unit_price' => $unitPrice,
            'total' => $total,
            'currency' => $unitPrice->currency(),
        ];
    }

    /**
     * Checks whether the requested slot fits within the space's capacity across overlapping non-cancelled bookings.
     */
    public function isAvailable(
        HubSpace $space,
        string $startDate,
        string $startTime,
        string $endDate,
        string $endTime,
        int $requestedSeats,
    ): bool {
        return $this->conflictMessage(
            space: $space,
            startDate: $startDate,
            startTime: $startTime,
            endDate: $endDate,
            endTime: $endTime,
            requestedSeats: $requestedSeats,
        ) === null;
    }

    /**
     * Throws 409 Conflict when an overlapping non-cancelled booking exhausts the space's exclusivity or seat capacity.
     *
     * @throws ConflictHttpException
     */
    public function assertAvailable(
        HubSpace $space,
        string $startDate,
        string $startTime,
        string $endDate,
        string $endTime,
        int $requestedSeats,
    ): void {
        $message = $this->conflictMessage(
            space: $space,
            startDate: $startDate,
            startTime: $startTime,
            endDate: $endDate,
            endTime: $endTime,
            requestedSeats: $requestedSeats,
        );

        if ($message !== null) {
            throw new ConflictHttpException($message);
        }
    }

    private function conflictMessage(
        HubSpace $space,
        string $startDate,
        string $startTime,
        string $endDate,
        string $endTime,
        int $requestedSeats,
    ): ?string {
        $timezone = (string) config('tfn.display_timezone', 'Africa/Lagos');
        $candidateStart = CarbonImmutable::parse("{$startDate} {$startTime}", $timezone);
        $candidateEnd = CarbonImmutable::parse("{$endDate} {$endTime}", $timezone);

        $candidates = HubBooking::query()
            ->where('space_id', $space->id)
            ->where('status', '!=', HubBookingStatus::Cancelled->value)
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->get(['id', 'seats', 'start_date', 'start_time', 'end_date', 'end_time']);

        $overlapping = $candidates->filter(function (HubBooking $booking) use ($timezone, $candidateStart, $candidateEnd): bool {
            $existingStart = $booking->startDateTime($timezone);
            $existingEnd = $booking->endDateTime($timezone);

            return $existingStart->lt($candidateEnd) && $existingEnd->gt($candidateStart);
        });

        if ($overlapping->isEmpty()) {
            return null;
        }

        if ($space->isExclusive()) {
            return "{$space->name} is already booked for the selected date and time.";
        }

        $peakOccupiedSeats = $this->peakConcurrentSeats($overlapping, $timezone, $candidateStart, $candidateEnd);

        if (($peakOccupiedSeats + $requestedSeats) > $space->capacity) {
            $remaining = max(0, $space->capacity - $peakOccupiedSeats);

            return "Not enough seats available in {$space->name} for the selected period ({$remaining} seat(s) left, {$requestedSeats} requested).";
        }

        return null;
    }

    /**
     * Sweep-line peak concurrent seat usage within [candidateStart, candidateEnd).
     *
     * @param  Collection<int, HubBooking>  $overlapping
     */
    private function peakConcurrentSeats(
        Collection $overlapping,
        string $timezone,
        CarbonImmutable $candidateStart,
        CarbonImmutable $candidateEnd,
    ): int {
        /** @var list<array{ts: int, delta: int}> $events */
        $events = [];

        foreach ($overlapping as $booking) {
            $existingStart = $booking->startDateTime($timezone);
            $existingEnd = $booking->endDateTime($timezone);

            $effectiveStart = $existingStart->gt($candidateStart) ? $existingStart : $candidateStart;
            $effectiveEnd = $existingEnd->lt($candidateEnd) ? $existingEnd : $candidateEnd;

            if ($effectiveStart->lt($effectiveEnd)) {
                $events[] = ['ts' => $effectiveStart->getTimestamp(), 'delta' => $booking->seats];
                $events[] = ['ts' => $effectiveEnd->getTimestamp(), 'delta' => -$booking->seats];
            }
        }

        usort($events, static function (array $a, array $b): int {
            if ($a['ts'] !== $b['ts']) {
                return $a['ts'] <=> $b['ts'];
            }

            // Departures (-delta) before arrivals (+delta) at identical boundary timestamps.
            return $a['delta'] <=> $b['delta'];
        });

        $current = 0;
        $peak = 0;

        foreach ($events as $event) {
            $current += $event['delta'];
            if ($current > $peak) {
                $peak = $current;
            }
        }

        return $peak;
    }

    private function resolveSpace(mixed $rawSpace): ?HubSpace
    {
        if (! is_string($rawSpace) || trim($rawSpace) === '') {
            return null;
        }

        return HubSpace::query()
            ->active()
            ->with(['prices'])
            ->where('slug', strtolower(trim($rawSpace)))
            ->first();
    }

    private function resolvePlan(mixed $rawPlan): ?HubPlan
    {
        if ($rawPlan instanceof HubPlan) {
            return $rawPlan;
        }

        if (! is_string($rawPlan) || trim($rawPlan) === '') {
            return null;
        }

        return HubPlan::tryFrom(strtolower(trim($rawPlan)));
    }

    private function computeEndDate(CarbonImmutable $startDate, HubPlan $plan, int $units): CarbonImmutable
    {
        return match ($plan) {
            HubPlan::Hourly => $startDate,
            HubPlan::Daily => $startDate->addDays($units - 1),
            HubPlan::Monthly => $startDate->addMonthsNoOverflow($units)->subDay(),
            HubPlan::Annual => $startDate->addMonthsNoOverflow($units * 12)->subDay(),
        };
    }

    private function parseStrictDate(string $value, string $timezone): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);

        if (! ($parsed instanceof CarbonImmutable) || $parsed->format('Y-m-d') !== $value) {
            return null;
        }

        return $parsed->startOfDay();
    }

    private function parseTimeMinutes(string $value): ?int
    {
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
            return null;
        }

        return $this->timeToMinutes($value);
    }

    private function timeToMinutes(string $value): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $value));

        return ($hours * 60) + $minutes;
    }
}
