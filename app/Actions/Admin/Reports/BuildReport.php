<?php

declare(strict_types=1);

namespace App\Actions\Admin\Reports;

use App\Enums\CohortStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\HubBookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReportType;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\SessionAttendance;
use App\Support\HubHours;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every figure is computed from records at request time. Amounts are integer kobo plus a naira string.
 * Grouping is done in PHP so SQLite and MySQL give the same Lagos-time answers.
 */
final class BuildReport
{
    public function __construct(
        private readonly CohortHealthReport $cohortHealth,
    ) {}

    /**
     * @return array<array-key, mixed>
     */
    public function handle(ReportType $type, ReportPeriod $period): array
    {
        return match ($type) {
            ReportType::Conversion => $this->conversion($period),
            ReportType::Completion => $this->completion($period),
            ReportType::Attendance => $this->attendance($period),
            ReportType::HubOccupancy => $this->hubOccupancy($period),
            ReportType::AdmissionsFunnel => $this->funnel($period),
            ReportType::Revenue => $this->revenue($period),
            ReportType::ApplicantSources => $this->sources($period),
            ReportType::LearnersByProgramme => $this->learners($period),
            ReportType::CohortHealth => $this->cohortHealth->handle(),
        };
    }

    /**
     * Applications sent in from the website (not ones staff recorded), dated by submission.
     *
     * @return Builder<Application>
     */
    private function requests(ReportPeriod $period): Builder
    {
        $query = Application::query()
            ->whereNotNull('submitted_at')
            ->where('consent_version', '!=', Application::CONSENT_ADMIN_RECORDED);

        $period->apply($query, 'submitted_at');

        return $query;
    }

    private function percent(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round($part * 100 / $whole, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function conversion(ReportPeriod $period): array
    {
        $requests = $this->requests($period)->count();
        $paid = $this->requests($period)
            ->whereHas('payments', static fn (Builder $p) => $p->where('status', PaymentStatus::Paid->value))
            ->count();

        return ['requests' => $requests, 'paid' => $paid, 'conversion_percent' => $this->percent($paid, $requests)];
    }

    /**
     * Learners who started a cohort that has now completed. The period applies to the cohort end date.
     *
     * @return array<string, mixed>
     */
    private function completion(ReportPeriod $period): array
    {
        $started = Enrolment::query()
            ->whereHas('cohort', static function (Builder $cohort) use ($period): void {
                $cohort->where('status', CohortStatus::Completed->value);

                if ($period->from !== null) {
                    $cohort->whereDate('end_date', '>=', $period->from->toDateString());
                }

                if ($period->to !== null) {
                    $cohort->whereDate('end_date', '<=', $period->to->toDateString());
                }
            })
            ->where(static function (Builder $query): void {
                $query->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
                    ->orWhere(static function (Builder $left): void {
                        $left->where('status', EnrolmentStatus::Withdrawn->value)->whereNotNull('activated_at');
                    });
            });

        $total = (clone $started)->count();
        $completed = (clone $started)->where('status', EnrolmentStatus::Completed->value)->count();

        return ['started' => $total, 'completed' => $completed, 'completion_percent' => $this->percent($completed, $total)];
    }

    /**
     * Attendance marks for sessions that started in the period.
     *
     * @return array<string, mixed>
     */
    private function attendance(ReportPeriod $period): array
    {
        $query = SessionAttendance::query()
            ->join('class_sessions', 'class_sessions.id', '=', 'session_attendances.class_session_id');
        $period->apply($query, 'class_sessions.starts_at');

        $total = (clone $query)->count();
        $present = (clone $query)->where('session_attendances.present', true)->count();

        return ['marks' => $total, 'present' => $present, 'attendance_percent' => $this->percent($present, $total)];
    }

    /**
     * Booked hours over open hours, per space. Defaults to the last 30 days.
     *
     * @return array<string, mixed>
     */
    private function hubOccupancy(ReportPeriod $period): array
    {
        $today = CarbonImmutable::now(ReportPeriod::timezone())->startOfDay();
        $to = ($period->to ?? $today)->startOfDay();
        $from = ($period->from ?? $to->subDays(29))->startOfDay();
        $first = $from->toDateString();
        $last = $to->toDateString();
        $days = max(0, (int) $from->diffInDays($to) + 1);
        $hours = HubHours::current();
        $open = HubHours::minutes($hours['opening_time']);
        $close = HubHours::minutes($hours['closing_time']);

        $bookings = HubBooking::query()
            ->whereIn('status', array_map(static fn (HubBookingStatus $s): string => $s->value, [
                HubBookingStatus::Confirmed, HubBookingStatus::Paid, HubBookingStatus::CheckedIn, HubBookingStatus::Completed,
            ]))
            ->whereDate('start_date', '<=', $last)
            ->whereDate('end_date', '>=', $first)
            ->get()
            ->groupBy('space_id');

        $spaces = HubSpace::query()->active()->orderBy('sort_order')->get()->map(
            function (HubSpace $space) use ($bookings, $first, $last, $days, $open, $close): array {
                $booked = 0;

                foreach ($bookings->get($space->id) ?? [] as $booking) {
                    $start = $booking->start_date->format('Y-m-d');
                    $end = $booking->end_date->format('Y-m-d');

                    for ($day = CarbonImmutable::parse(max($start, $first)); $day->toDateString() <= min($end, $last); $day = $day->addDay()) {
                        $date = $day->toDateString();
                        $begins = $date === $start ? HubHours::minutes($booking->start_time) : $open;
                        $ends = $date === $end ? HubHours::minutes($booking->end_time) : $close;
                        $booked += max(0, min($ends, $close) - max($begins, $open)) * ($space->price_per_seat ? $booking->seats : 1);
                    }
                }

                $available = max(0, $close - $open) * ($space->price_per_seat ? $space->capacity : 1) * $days;

                return [
                    'space_id' => $space->id,
                    'name' => $space->name,
                    'booked_hours' => round($booked / 60, 1),
                    'open_hours' => round($available / 60, 1),
                    'occupancy_percent' => $this->percent(min($booked, $available), $available),
                ];
            },
        )->values();

        return [
            'from' => $first,
            'to' => $last,
            'spaces' => $spaces->all(),
            'occupancy_percent' => $spaces->isEmpty() ? null : round((float) $spaces->avg('occupancy_percent'), 1),
        ];
    }

    /**
     * Website applications submitted in the period and how far each one got.
     *
     * @return array<string, mixed>
     */
    private function funnel(ReportPeriod $period): array
    {
        $paid = static fn (Builder $p) => $p->where('status', PaymentStatus::Paid->value);
        $enrolled = fn (array $statuses): int => $this->requests($period)
            ->whereIn('id', Enrolment::query()->whereIn('status', $statuses)->select('application_id'))
            ->count();

        $stages = [
            'applied' => $this->requests($period)->count(),
            // Asked to pay: has a payment attempt, or is at or past payment.
            'reached_payment' => $this->requests($period)->where(static function (Builder $query): void {
                $query->whereHas('payments')->orWhereIn('status', ['awaiting_payment', 'paid', 'enrolled']);
            })->count(),
            'paid' => $this->requests($period)->whereHas('payments', $paid)->count(),
            'active' => $enrolled([EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value]),
            'completed' => $enrolled([EnrolmentStatus::Completed->value]),
        ];

        return ['stages' => array_map(
            static fn (string $stage, int $count): array => ['stage' => $stage, 'count' => $count],
            array_keys($stages),
            array_values($stages),
        )];
    }

    /**
     * Money received per calendar month (Lagos). Hub money is recorded on bookings, so it is shown separately.
     *
     * @return array<string, mixed>
     */
    private function revenue(ReportPeriod $period): array
    {
        $courses = Payment::query()->where('status', PaymentStatus::Paid->value)->whereNotNull('paid_at');
        $period->apply($courses, 'paid_at');

        $hub = HubBooking::query()->where('status', '!=', HubBookingStatus::Cancelled->value)->whereNotNull('paid_at');
        $period->apply($hub, 'paid_at');

        $months = [];
        $add = static function (string $source, ?CarbonImmutable $paidAt, int $kobo) use (&$months): void {
            $month = (string) $paidAt?->setTimezone(ReportPeriod::timezone())->format('Y-m');
            $months[$month] ??= ['courses' => 0, 'hub' => 0];
            $months[$month][$source] += $kobo;
        };

        foreach ($courses->get(['paid_at', 'amount_due_kobo']) as $payment) {
            $add('courses', CarbonImmutable::make($payment->paid_at), (int) $payment->amount_due_kobo);
        }

        foreach ($hub->get(['paid_at', 'total_kobo']) as $booking) {
            $add('hub', CarbonImmutable::make($booking->getAttribute('paid_at')), (int) $booking->total_kobo);
        }

        ksort($months);
        $money = static fn (string $name, int $kobo): array => ["{$name}_kobo" => $kobo, $name => Money::fromKobo($kobo)->nairaString()];

        return [
            'months' => array_map(static fn (string $month, array $sum): array => [
                'month' => $month,
                ...$money('courses', $sum['courses']),
                ...$money('hub', $sum['hub']),
                ...$money('total', $sum['courses'] + $sum['hub']),
            ], array_keys($months), array_values($months)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sources(ReportPeriod $period): array
    {
        $counts = $this->requests($period)
            ->get(['id', 'heard_about'])
            ->countBy(static fn (Application $a): string => trim((string) $a->heard_about) !== '' ? (string) $a->heard_about : 'Not stated')
            ->sortKeys()
            ->sortDesc();

        return ['sources' => array_values($counts->map(
            static fn (int $count, string $source): array => ['source' => $source, 'applicants' => $count],
        )->all())];
    }

    /**
     * Active and completed learners; the period applies to when they became active.
     *
     * @return array<string, mixed>
     */
    private function learners(ReportPeriod $period): array
    {
        $query = Enrolment::query()->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value]);
        $period->apply($query, 'activated_at');

        $byProgramme = $query->get(['programme_id', 'status'])->groupBy('programme_id');
        $names = Programme::withTrashed()->whereIn('id', $byProgramme->keys())->pluck('name', 'id');

        return ['programmes' => array_values($byProgramme->map(static fn ($rows, string $id): array => [
            'programme_id' => $id,
            'name' => $names->get($id),
            'active' => $rows->where('status', EnrolmentStatus::Active)->count(),
            'completed' => $rows->where('status', EnrolmentStatus::Completed)->count(),
            'total' => $rows->count(),
        ])->sortBy([['total', 'desc'], ['name', 'asc']])->all())];
    }
}
