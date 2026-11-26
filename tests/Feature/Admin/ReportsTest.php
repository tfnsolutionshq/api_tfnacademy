<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\HubBookingStatus;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\SessionAttendance;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo('2027-03-15 12:00:00');
});

/**
 * @return array<string, mixed>
 */
function adminReport(string $name, string $query = ''): array
{
    return (array) test()->getJson("/api/v1/admin/reports/{$name}?{$query}")->assertOk()->json('data');
}

/**
 * Four website applications (one paid, one with an open payment) and one staff-recorded application.
 */
function admissionsData(): void
{
    $programme = Programme::factory()->create();
    $make = fn (array $attributes): Application => Application::factory()->create(['programme_id' => $programme->id, ...$attributes]);

    $paid = $make(['status' => ApplicationStatus::Enrolled, 'heard_about' => 'Instagram', 'submitted_at' => '2027-03-01 10:00:00']);
    Payment::factory()->paid()->create(['application_id' => $paid->id, 'amount_due_kobo' => 15_000_000, 'paid_at' => '2027-03-02 10:00:00']);
    Enrolment::factory()->create(['application_id' => $paid->id, 'status' => EnrolmentStatus::Completed, 'activated_at' => '2027-03-03 10:00:00']);

    $waiting = $make(['status' => ApplicationStatus::AwaitingPayment, 'heard_about' => 'Instagram', 'submitted_at' => '2027-03-05 10:00:00']);
    Payment::factory()->create(['application_id' => $waiting->id]);

    $make(['heard_about' => 'A friend', 'submitted_at' => '2027-03-06 10:00:00']);
    $make(['heard_about' => null, 'submitted_at' => '2027-01-10 10:00:00']);
    $make(['consent_version' => Application::CONSENT_ADMIN_RECORDED, 'heard_about' => 'Instagram']);
}

test('conversion, funnel and applicant sources count website applications', function (): void {
    actingAsRole('super-admin');
    admissionsData();

    expect(adminReport('conversion'))->toBe(['requests' => 4, 'paid' => 1, 'conversion_percent' => 25])
        ->and(adminReport('conversion', 'from=2027-03-01&to=2027-03-31'))->toBe(['requests' => 3, 'paid' => 1, 'conversion_percent' => 33.3])
        ->and(collect(adminReport('admissions-funnel')['stages'])->pluck('count', 'stage')->all())
        ->toBe(['applied' => 4, 'reached_payment' => 2, 'paid' => 1, 'active' => 1, 'completed' => 1])
        ->and(adminReport('applicant-sources')['sources'])->toBe([
            ['source' => 'Instagram', 'applicants' => 2],
            ['source' => 'A friend', 'applicants' => 1],
            ['source' => 'Not stated', 'applicants' => 1],
        ]);
});

test('revenue is grouped by Lagos month with hub money shown separately', function (): void {
    actingAsRole('super-admin');
    // 23:30 UTC on 31 January is already February in Lagos.
    Payment::factory()->paid()->create(['amount_due_kobo' => 100_000, 'paid_at' => '2027-01-31 23:30:00']);
    Payment::factory()->paid()->create(['amount_due_kobo' => 200_000, 'paid_at' => '2027-03-02 10:00:00']);
    Payment::factory()->create(['amount_due_kobo' => 999_999]);
    HubBooking::factory()->create(['status' => HubBookingStatus::Paid, 'total_kobo' => 50_000])
        ->forceFill(['paid_at' => '2027-03-03 09:00:00'])->save();

    expect(adminReport('revenue')['months'])->toBe([
        ['month' => '2027-02', 'courses_kobo' => 100_000, 'courses' => '1000.00', 'hub_kobo' => 0, 'hub' => '0.00', 'total_kobo' => 100_000, 'total' => '1000.00'],
        ['month' => '2027-03', 'courses_kobo' => 200_000, 'courses' => '2000.00', 'hub_kobo' => 50_000, 'hub' => '500.00', 'total_kobo' => 250_000, 'total' => '2500.00'],
    ])->and(adminReport('revenue', 'from=2027-03-01')['months'])->toHaveCount(1);
});

test('completion, learners by programme, attendance and cohort health', function (): void {
    actingAsRole('super-admin');
    $programme = Programme::factory()->create(['name' => 'Frontend']);

    $done = Cohort::factory()->create(['programme_id' => $programme->id, 'status' => 'completed', 'end_date' => '2027-02-28']);
    $enrol = fn (Cohort $cohort, EnrolmentStatus $status, ?string $activated = '2027-01-05'): Enrolment => Enrolment::factory()->create([
        'application_id' => Application::factory()->create(['programme_id' => $programme->id]),
        'cohort_id' => $cohort->id,
        'status' => $status,
        'activated_at' => $activated,
    ]);
    $enrol($done, EnrolmentStatus::Completed);
    $enrol($done, EnrolmentStatus::Completed);
    $enrol($done, EnrolmentStatus::Withdrawn);
    // Withdrawn before ever starting does not count.
    $enrol($done, EnrolmentStatus::Withdrawn, null);

    $running = Cohort::factory()->create(['programme_id' => $programme->id, 'status' => 'running', 'name' => 'Live']);
    $good = $enrol($running, EnrolmentStatus::Active);
    $slow = $enrol($running, EnrolmentStatus::Active);
    $absent = $enrol($running, EnrolmentStatus::Active);
    EnrolmentAssessment::query()->create(['enrolment_id' => $good->id, 'completion_percent' => 90]);
    EnrolmentAssessment::query()->create(['enrolment_id' => $slow->id, 'completion_percent' => 30]);

    foreach (['2027-03-01', '2027-03-13'] as $date) {
        $session = ClassSession::factory()->create(['cohort_id' => $running->id, 'starts_at' => "{$date} 09:00:00", 'ends_at' => "{$date} 11:00:00"]);
        foreach ([$good, $slow, $absent] as $member) {
            // The third learner attended the first class only.
            $present = ! ($member->is($absent) && $date === '2027-03-13');
            SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $member->id, 'present' => $present]);
        }
    }

    expect(adminReport('completion'))->toBe(['started' => 3, 'completed' => 2, 'completion_percent' => 66.7])
        ->and(adminReport('completion', 'from=2027-03-01'))->toBe(['started' => 0, 'completed' => 0, 'completion_percent' => null])
        ->and(adminReport('attendance'))->toBe(['marks' => 6, 'present' => 5, 'attendance_percent' => 83.3])
        ->and(adminReport('attendance', 'from=2027-03-10'))->toBe(['marks' => 3, 'present' => 2, 'attendance_percent' => 66.7])
        ->and(adminReport('learners-by-programme')['programmes'])->toBe([
            ['programme_id' => $programme->id, 'name' => 'Frontend', 'active' => 3, 'completed' => 2, 'total' => 5],
        ]);

    $health = adminReport('cohort-health')[0];
    $reasons = collect($health['at_risk'])->pluck('reasons', 'enrolment_id')->all();

    expect($health['name'])->toBe('Live')
        ->and($health['learners'])->toBe(3)
        ->and($health['average_progress_percent'])->toEqual(60)
        ->and($health['attendance_percent'])->toBe(83.3)
        ->and($health['at_risk_count'])->toBe(2)
        ->and($reasons[$slow->id])->toBe(['low_progress'])
        ->and($reasons[$absent->id])->toBe(['inactive']);
});

test('hub occupancy is booked hours over open hours', function (): void {
    actingAsRole('super-admin');
    $space = HubSpace::factory()->create(['capacity' => 10, 'price_per_seat' => false]);
    $booking = fn (HubBookingStatus $status, string $start, string $end) => HubBooking::factory()->create([
        'space_id' => $space->id, 'status' => $status,
        'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'start_time' => $start, 'end_time' => $end,
    ]);
    $booking(HubBookingStatus::Confirmed, '09:00', '14:00');
    $booking(HubBookingStatus::Requested, '14:00', '18:00');

    $data = adminReport('hub-occupancy', 'from=2027-03-10&to=2027-03-11');

    expect($data['spaces'][0]['booked_hours'])->toEqual(5)
        ->and($data['spaces'][0]['open_hours'])->toEqual(20)
        ->and($data['occupancy_percent'])->toEqual(25);

    $this->getJson('/api/v1/admin/reports/hub-occupancy?from=2020-01-01&to=2027-01-01')->assertJsonValidationErrors(['from']);
});

test('reports need reports.view, validate their dates and reject unknown names', function (): void {
    $this->getJson('/api/v1/admin/reports/conversion')->assertUnauthorized();

    actingAsRole('finance-officer');
    $this->getJson('/api/v1/admin/reports/conversion')->assertForbidden();

    actingAsRole('admin');
    $this->getJson('/api/v1/admin/reports/conversion')->assertOk();
    $this->getJson('/api/v1/admin/reports/conversion?from=2027-03-10&to=2027-03-01')->assertJsonValidationErrors(['to']);
    $this->getJson('/api/v1/admin/reports/conversion?from=yesterday')->assertJsonValidationErrors(['from']);
    $this->getJson('/api/v1/admin/reports/nonsense')->assertNotFound();
});

test('the dashboard computes figures from records and shows only what the caller may see', function (): void {
    admissionsData();
    $open = Cohort::factory()->create(['seats_total' => 20, 'seats_reserved' => 2, 'seats_taken' => 3, 'status' => 'open']);
    Payment::factory()->transfer()->create([
        'status' => 'awaiting_verification',
        'application_id' => Application::factory()->create(['programme_id' => $open->programme_id, 'status' => ApplicationStatus::AwaitingPayment]),
    ]);
    HubBooking::factory()->create();

    actingAsRole('super-admin');
    $data = (array) $this->getJson('/api/v1/admin/dashboard')->assertOk()->json('data');
    $attention = collect($data['needs_attention'])->pluck('count', 'key')->all();

    expect($data['kpis']['revenue_collected_kobo'])->toBe(15_000_000)
        ->and($data['kpis']['revenue_collected'])->toBe('150000.00')
        ->and($data['kpis']['transfers_to_confirm'])->toBe(1)
        ->and($data['kpis']['awaiting_allocation'])->toBe(1)
        ->and($data['kpis']['seats_open'])->toBeGreaterThanOrEqual(15)
        ->and($data['kpis']['new_requests'])->toBeGreaterThanOrEqual(1)
        ->and($attention['hub_requests'])->toBe(1)
        ->and($attention['failed_jobs'])->toBe(0)
        ->and($attention)->toHaveKeys(['requests', 'allocation_queue', 'transfers_to_confirm', 'ready_for_certificates'])
        ->and(collect($data['cohorts'])->firstWhere('id', $open->id)['seats_left'])->toBe(15)
        ->and($data)->toHaveKey('recent_activity');

    actingAsRole('support');
    $limited = (array) $this->getJson('/api/v1/admin/dashboard')->assertOk()->json('data');

    expect($limited['kpis'])->not->toHaveKeys(['revenue_collected', 'revenue_collected_kobo', 'transfers_to_confirm', 'seats_open'])
        ->and($limited)->not->toHaveKey('recent_activity')
        ->and($limited)->not->toHaveKey('cohorts')
        ->and(collect($limited['needs_attention'])->pluck('key')->all())->not->toContain('transfers_to_confirm', 'hub_requests');

    actingAsRole('student');
    $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
});
