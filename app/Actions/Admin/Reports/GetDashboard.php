<?php

declare(strict_types=1);

namespace App\Actions\Admin\Reports;

use App\Actions\Admin\Audit\ListActivity;
use App\Actions\Admin\Certificates\CertificateEligibility;
use App\Actions\Admin\Finance\FinanceKpis;
use App\Actions\Admin\Inbox\ListInboxRequests;
use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\HubBookingStatus;
use App\Enums\InboxStatus;
use App\Enums\StudentStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\HubBooking;
use App\Models\InboxRequest;
use App\Models\User;
use App\Support\Features;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Each block is included only when the caller holds the permission for that data, so the dashboard never shows
 * someone figures they could not open elsewhere.
 */
final class GetDashboard
{
    public function __construct(
        private readonly FinanceKpis $finance,
        private readonly ListInboxRequests $inbox,
        private readonly CertificateEligibility $certificates,
        private readonly ListActivity $activity,
    ) {}

    /**
     * @return array{kpis: array<string, mixed>, needs_attention: list<array{key: string, count: int}>, cohorts?: list<array<string, mixed>>, recent_activity?: Collection<int, AuditLog>}
     */
    public function handle(User $user): array
    {
        $kpis = [];
        $attention = [];

        if ($user->can('viewAny', InboxRequest::class)) {
            $new = $this->inbox->query($user)->where('status', InboxStatus::New->value)->count();
            $kpis['new_requests'] = $new;
            $attention[] = ['key' => 'requests', 'count' => $new];
        }

        if ($user->can('cohorts.view-any')) {
            $kpis['seats_open'] = (int) Cohort::query()
                ->where('status', CohortStatus::Open->value)
                ->get(['seats_total', 'seats_reserved', 'seats_taken'])
                ->sum(static fn (Cohort $c): int => max(0, $c->seats_total - $c->seats_reserved - $c->seats_taken));
        }

        if ($user->can('students.view-any')) {
            $kpis['active_students'] = User::query()->students()->withStudentStatus(StudentStatus::Active)->count();
        }

        if ($user->can('applications.view-any')) {
            // Same rule as the admissions allocation queue.
            $queue = Application::query()
                ->whereIn('status', [ApplicationStatus::Paid->value, ApplicationStatus::Enrolled->value])
                ->whereNull('cohort_id')
                ->whereNotNull('submitted_at')
                ->count();
            $kpis['awaiting_allocation'] = $queue;
            $attention[] = ['key' => 'allocation_queue', 'count' => $queue];
        }

        if ($user->can('payments.view-any')) {
            $finance = $this->finance->handle();
            $revenue = $finance['revenue_collected_kobo'];
            $kpis['revenue_collected_kobo'] = $revenue;
            $kpis['revenue_collected'] = Money::fromKobo($revenue)->nairaString();
            $kpis['transfers_to_confirm'] = $finance['transfers_to_confirm']['count'];
            $attention[] = ['key' => 'transfers_to_confirm', 'count' => $finance['transfers_to_confirm']['count']];
        }

        if ($user->can('hub-bookings.view-any') && Features::enabled('hub')) {
            $attention[] = ['key' => 'hub_requests', 'count' => HubBooking::query()->where('status', HubBookingStatus::Requested->value)->count()];
        }

        if ($user->can('certificates.view-any')) {
            $attention[] = ['key' => 'ready_for_certificates', 'count' => $this->certificates->scopeReady(Enrolment::query())->count()];
        }

        // Background work that gave up (see `php artisan queue:failed`).
        if ($user->can('settings.view')) {
            $attention[] = ['key' => 'failed_jobs', 'count' => DB::table((string) config('queue.failed.table', 'failed_jobs'))->count()];
        }

        $dashboard = ['kpis' => $kpis, 'needs_attention' => $attention];

        if ($user->can('cohorts.view-any')) {
            $dashboard['cohorts'] = array_values(Cohort::query()
                ->with('programme')
                ->whereIn('status', [CohortStatus::Open->value, CohortStatus::Running->value])
                ->orderBy('start_date')
                ->limit(20)
                ->get()
                ->map(static fn (Cohort $c): array => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'programme' => $c->programme->name ?? null,
                    'status' => $c->status->value,
                    'start_date' => $c->start_date?->toDateString(),
                    'seats_total' => $c->seats_total,
                    'seats_taken' => $c->seats_taken,
                    'seats_left' => max(0, $c->seats_total - $c->seats_reserved - $c->seats_taken),
                ])
                ->all());
        }

        if ($user->can('audit-logs.view-any')) {
            $dashboard['recent_activity'] = $this->activity->query()->latest()->limit(10)->get();
        }

        return $dashboard;
    }
}
