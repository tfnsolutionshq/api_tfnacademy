<?php

declare(strict_types=1);

use App\Actions\Admin\Certificates\CertificateEligibility;
use App\Actions\Student\Schedule\SessionLinkWindow;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\SessionMode;
use App\Enums\SettingType;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\CalendarFeedToken;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\Role;
use App\Models\SessionAttendance;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    seedRolesAndPermissions();
    // A fixed "now": 12:00 UTC on 10 March 2026 is 13:00 in Lagos.
    $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'UTC'));

    $this->programme = Programme::factory()->create(['name' => 'Web Development']);
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort A']);
    $this->otherCohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort B']);

    $this->student = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->enrolment = schedEnrolment($this->student, $this->cohort);
    Sanctum::actingAs($this->student);
});

function schedEnrolment(User $user, Cohort $cohort, EnrolmentStatus $status = EnrolmentStatus::Active): Enrolment
{
    $app = Application::factory()->create(['programme_id' => $cohort->programme_id, 'email' => $user->email, 'status' => ApplicationStatus::Enrolled]);

    return Enrolment::factory()->create([
        'application_id' => $app->id, 'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'user_id' => $user->id,
        'status' => $status, 'activated_at' => now()->subDay(),
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function schedSession(Cohort $cohort, string $startsAt, array $attributes = []): ClassSession
{
    $start = Carbon::parse($startsAt, 'UTC');

    return ClassSession::factory()->create([
        'cohort_id' => $cohort->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHours(2),
        ...$attributes,
    ]);
}

function schedWindow(int $minutes): void
{
    Setting::query()->updateOrCreate(['key' => 'schedule.link_visible_minutes_before'], ['value' => (string) $minutes, 'type' => SettingType::Integer, 'is_public' => false]);
    // In production each request gets a fresh instance; a test shares one app between requests.
    schedFreshRequest();
}

function schedFreshRequest(): void
{
    app()->forgetScopedInstances();

    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
}

/** @return list<string> titles of a list response, in order */
function schedTitles(array $json): array
{
    return array_column($json['data'], 'title');
}

/* ---- the lists ---- */

test('upcoming lists sessions that have not finished, earliest first; past lists ended ones, newest first', function (): void {
    schedSession($this->cohort, '2026-03-09 09:00:00', ['title' => 'Yesterday']);
    schedSession($this->cohort, '2026-03-02 09:00:00', ['title' => 'Last week']);
    schedSession($this->cohort, '2026-03-10 11:00:00', ['title' => 'Happening now']);
    schedSession($this->cohort, '2026-03-12 09:00:00', ['title' => 'Thursday']);
    schedSession($this->cohort, '2026-03-11 09:00:00', ['title' => 'Wednesday']);

    $upcoming = $this->getJson('/api/v1/student/schedule/upcoming')->assertOk();
    expect(schedTitles($upcoming->json()))->toBe(['Happening now', 'Wednesday', 'Thursday'])
        ->and(array_column($upcoming->json('data'), 'state'))->toBe(['in_progress', 'upcoming', 'upcoming']);

    expect(schedTitles($this->getJson('/api/v1/student/schedule/past')->json()))->toBe(['Yesterday', 'Last week']);

    // The same list, the other way round.
    expect(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?sort=-starts_at')->json()))->toBe(['Thursday', 'Wednesday', 'Happening now'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/past?sort=starts_at')->json()))->toBe(['Last week', 'Yesterday']);
});

test('sessions of other cohorts, withdrawn places and other students are never listed', function (): void {
    schedSession($this->cohort, '2026-03-11 09:00:00', ['title' => 'Mine']);
    schedSession($this->otherCohort, '2026-03-11 10:00:00', ['title' => 'Other cohort']);
    schedSession($this->otherCohort, '2026-03-05 10:00:00', ['title' => 'Other cohort, past']);

    expect(schedTitles($this->getJson('/api/v1/student/schedule/upcoming')->json()))->toBe(['Mine'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/past')->json()))->toBe([]);

    // Asking for the other cohort by filter finds nothing and says nothing.
    $this->getJson("/api/v1/student/schedule/upcoming?filter[cohort_id]={$this->otherCohort->id}")->assertOk()->assertJsonCount(0, 'data');

    // A place that was withdrawn, or never paid for, sees nothing.
    $this->enrolment->update(['status' => EnrolmentStatus::Withdrawn]);
    $this->getJson('/api/v1/student/schedule/upcoming')->assertOk()->assertJsonCount(0, 'data');

    $other = userWithRole('student', ['email' => 'bola@gmail.com']);
    schedEnrolment($other, $this->otherCohort, EnrolmentStatus::Paid);
    Sanctum::actingAs($other);
    $this->getJson('/api/v1/student/schedule/upcoming')->assertOk()->assertJsonCount(0, 'data');
});

test('a finished cohort stays readable, alongside an active one, and can be filtered', function (): void {
    $this->enrolment->update(['status' => EnrolmentStatus::Completed]);
    schedEnrolment($this->student, $this->otherCohort);
    schedSession($this->cohort, '2026-03-05 09:00:00', ['title' => 'Old cohort']);
    schedSession($this->otherCohort, '2026-03-11 09:00:00', ['title' => 'Current cohort']);

    expect(schedTitles($this->getJson('/api/v1/student/schedule/past')->json()))->toBe(['Old cohort'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/upcoming')->json()))->toBe(['Current cohort'])
        ->and(schedTitles($this->getJson("/api/v1/student/schedule/past?filter[cohort_id]={$this->cohort->id}")->json()))->toBe(['Old cohort']);
});

test('times are UTC and academy-local (Africa/Lagos), and day filters count Lagos days', function (): void {
    // 23:30 UTC on 11 March is 00:30 on 12 March in Lagos.
    schedSession($this->cohort, '2026-03-11 23:30:00', ['title' => 'Late night']);
    schedSession($this->cohort, '2026-03-12 08:00:00', ['title' => 'Morning']);

    $rows = $this->getJson('/api/v1/student/schedule/upcoming')->assertOk()->json('data');

    expect($rows[0])->toMatchArray([
        'starts_at' => '2026-03-11T23:30:00+00:00',
        'starts_at_local' => '2026-03-12T00:30:00+01:00',
        'ends_at_local' => '2026-03-12T02:30:00+01:00',
        'timezone' => 'Africa/Lagos',
    ])
        ->and($rows[1]['starts_at'])->toBe('2026-03-12T08:00:00+00:00')
        ->and($rows[1]['starts_at_local'])->toBe('2026-03-12T09:00:00+01:00');

    // "12 March" in Lagos starts at 23:00 UTC on the 11th, so the late-night class belongs to it.
    expect(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?filter[from]=2026-03-12')->json()))->toBe(['Late night', 'Morning'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?filter[to]=2026-03-11')->json()))->toBe([])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?filter[from]=2026-03-12&filter[to]=2026-03-12')->json()))->toBe(['Late night', 'Morning'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?filter[from]=2026-03-13')->json()))->toBe([]);
});

test('search, the mode filter, and the whitelist of filters and sorts', function (): void {
    schedSession($this->cohort, '2026-03-11 09:00:00', ['title' => 'HTML basics', 'mode' => SessionMode::InPerson, 'location' => 'Lab 2']);
    schedSession($this->cohort, '2026-03-12 09:00:00', ['title' => 'CSS online', 'mode' => SessionMode::Online, 'location' => null, 'link' => 'https://meet.example.com/abc']);

    expect(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?filter[mode]=online')->json()))->toBe(['CSS online'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?filter[mode]=in_person')->json()))->toBe(['HTML basics'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?q=html')->json()))->toBe(['HTML basics'])
        ->and(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?q=lab')->json()))->toBe(['HTML basics']);

    foreach ([
        'filter[status]=x', 'filter[link]=x', 'filter[mode]=hybrid', 'filter[cohort_id]=not-a-uuid', 'filter[from]=10-03-2026', 'filter[to]=tomorrow',
        'sort=title', 'sort=-link', 'sort=starts_at,title', 'per_page=0', 'per_page=101', 'per_page=abc', 'page=0', 'page=-1',
    ] as $bad) {
        foreach (['upcoming', 'past'] as $list) {
            $this->getJson("/api/v1/student/schedule/{$list}?{$bad}")->assertUnprocessable();
        }
    }
});

test('pagination: default 15, a maximum of 100, pages and totals', function (): void {
    foreach (range(1, 17) as $n) {
        schedSession($this->cohort, Carbon::parse('2026-03-11 06:00:00', 'UTC')->addHours($n)->toDateTimeString(), ['title' => sprintf('Class %02d', $n)]);
    }

    $first = $this->getJson('/api/v1/student/schedule/upcoming')->assertOk();
    expect($first->json('data'))->toHaveCount(15)
        ->and($first->json('meta.total'))->toBe(17)
        ->and($first->json('meta.per_page'))->toBe(15);

    expect(schedTitles($this->getJson('/api/v1/student/schedule/upcoming?page=2')->json()))->toBe(['Class 16', 'Class 17']);
    expect($this->getJson('/api/v1/student/schedule/upcoming?per_page=5&page=2')->json('data'))->toHaveCount(5);
    expect($this->getJson('/api/v1/student/schedule/upcoming?per_page=100')->assertOk()->json('data'))->toHaveCount(17);
    $this->getJson('/api/v1/student/schedule/upcoming?per_page=1&page=99')->assertOk()->assertJsonCount(0, 'data');
});

test('a list makes a fixed number of queries however many sessions there are', function (): void {
    // The first requests warm the permission cache; measure after that.
    $this->getJson('/api/v1/student/schedule/upcoming')->assertOk();
    $this->getJson('/api/v1/student/schedule/past')->assertOk();

    $count = function (int $sessions): array {
        schedFreshRequest();
        ClassSession::query()->delete();
        foreach (range(1, $sessions) as $n) {
            schedSession($this->cohort, Carbon::parse('2026-03-11 06:00:00', 'UTC')->addHours($n)->toDateTimeString(), ['mode' => SessionMode::Online, 'link' => "https://meet.example.com/{$n}"]);
            schedSession($this->cohort, Carbon::parse('2026-03-01 06:00:00', 'UTC')->addHours($n)->toDateTimeString());
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/student/schedule/upcoming')->assertOk();
        $upcoming = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->getJson('/api/v1/student/schedule/past')->assertOk();
        $past = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$upcoming, $past];
    };

    expect($count(8))->toBe($count(2));
});

/* ---- one session ---- */

test('one session shows its details, and someone else\'s is the same 404 as a missing one', function (): void {
    $mine = schedSession($this->cohort, '2026-03-11 09:00:00', ['title' => 'Mine', 'location' => 'Lab 2']);
    $theirs = schedSession($this->otherCohort, '2026-03-11 09:00:00');

    $this->getJson("/api/v1/student/schedule/sessions/{$mine->id}")->assertOk()
        ->assertJsonPath('data.title', 'Mine')
        ->assertJsonPath('data.cohort.name', 'Cohort A')
        ->assertJsonPath('data.programme.name', 'Web Development')
        ->assertJsonPath('data.location', 'Lab 2');

    $gone = $this->getJson('/api/v1/student/schedule/sessions/'.fake()->uuid());
    $foreign = $this->getJson("/api/v1/student/schedule/sessions/{$theirs->id}");
    $foreign->assertNotFound();
    expect($foreign->json())->toBe($gone->json());

    $this->getJson("/api/v1/student/schedule/sessions/{$theirs->id}/calendar")->assertNotFound();
    $this->getJson('/api/v1/student/schedule/sessions/not-a-uuid')->assertNotFound();
});

/* ---- the meeting link window ---- */

test('the meeting link is hidden until 30 minutes before the start, and hidden again after the end', function (): void {
    $session = schedSession($this->cohort, '2026-03-10 14:00:00', ['title' => 'Online class', 'mode' => SessionMode::Online, 'location' => null, 'link' => 'https://meet.example.com/room-1']);
    $show = fn () => $this->getJson("/api/v1/student/schedule/sessions/{$session->id}")->assertOk();

    // 12:00 now, class at 14:00: the link appears from 13:30.
    expect($show()->json('data.link'))->toBeNull()
        ->and($show()->json('data.link_visible_from'))->toBe('2026-03-10T13:30:00+00:00')
        ->and($this->getJson('/api/v1/student/schedule/upcoming')->json('data.0.link'))->toBeNull();

    $this->travelTo(Carbon::parse('2026-03-10 13:29:59', 'UTC'));
    expect($show()->json('data.link'))->toBeNull();

    $this->travelTo(Carbon::parse('2026-03-10 13:30:00', 'UTC'));
    expect($show()->json('data.link'))->toBe('https://meet.example.com/room-1')
        ->and($this->getJson('/api/v1/student/schedule/upcoming')->json('data.0.link'))->toBe('https://meet.example.com/room-1');

    $this->travelTo(Carbon::parse('2026-03-10 15:59:59', 'UTC'));
    expect($show()->json('data.link'))->toBe('https://meet.example.com/room-1');

    $this->travelTo(Carbon::parse('2026-03-10 16:00:00', 'UTC'));
    expect($show()->json('data.link'))->toBeNull();
});

test('staff can change the window, including to zero, and a session without a link has no reveal time', function (): void {
    $session = schedSession($this->cohort, '2026-03-10 14:00:00', ['mode' => SessionMode::Online, 'link' => 'https://meet.example.com/r']);
    $inPerson = schedSession($this->cohort, '2026-03-10 14:00:00', ['title' => 'On site']);
    $show = fn (ClassSession $s) => $this->getJson("/api/v1/student/schedule/sessions/{$s->id}")->json('data');

    schedWindow(90);
    expect($show($session)['link'])->toBeNull()->and($show($session)['link_visible_from'])->toBe('2026-03-10T12:30:00+00:00');
    $this->travelTo(Carbon::parse('2026-03-10 12:30:00', 'UTC'));
    expect($show($session)['link'])->toBe('https://meet.example.com/r');

    schedWindow(0);
    $this->travelTo(Carbon::parse('2026-03-10 13:59:00', 'UTC'));
    expect($show($session)['link'])->toBeNull();
    $this->travelTo(Carbon::parse('2026-03-10 14:00:00', 'UTC'));
    expect($show($session)['link'])->toBe('https://meet.example.com/r');

    expect($show($inPerson)['link'])->toBeNull()->and($show($inPerson)['link_visible_from'])->toBeNull();
});

test('the window setting is editable by staff, validated, and starts at 30', function (): void {
    actingAsRole('super-admin');

    $this->getJson('/api/v1/admin/settings')->assertOk()->assertJsonPath('data.schedule.link_visible_minutes_before', 30);

    foreach ([-1, 1441, 'soon', null, 1.5] as $bad) {
        $this->putJson('/api/v1/admin/settings', ['schedule' => ['link_visible_minutes_before' => $bad]])->assertUnprocessable();
    }

    $this->putJson('/api/v1/admin/settings', ['schedule' => ['link_visible_minutes_before' => 45]])->assertOk();
    expect((new SessionLinkWindow)->minutes())->toBe(45);

    // A learner token cannot change it.
    Sanctum::actingAs($this->student);
    $this->putJson('/api/v1/admin/settings', ['schedule' => ['link_visible_minutes_before' => 1]])->assertForbidden();
});

test('the home screen and a live-class item follow the same window', function (): void {
    $session = schedSession($this->cohort, '2026-03-10 14:00:00', ['mode' => SessionMode::Online, 'link' => 'https://meet.example.com/live']);
    $level = ProgrammeLevel::factory()->create(['programme_id' => $this->programme->id]);
    $module = LevelModule::factory()->create(['programme_level_id' => $level->id, 'is_published' => true]);
    $item = ModuleItem::factory()->liveClass()->create(['level_module_id' => $module->id, 'class_session_id' => $session->id]);

    expect($this->getJson('/api/v1/student/dashboard')->json('data.upcoming_sessions.0'))->toMatchArray(['link' => null, 'link_visible_from' => '2026-03-10T13:30:00+00:00'])
        ->and($this->getJson("/api/v1/student/learn/items/{$item->id}")->json('data.session'))->toMatchArray(['link' => null, 'link_visible_from' => '2026-03-10T13:30:00+00:00']);

    $this->travelTo(Carbon::parse('2026-03-10 13:45:00', 'UTC'));
    expect($this->getJson('/api/v1/student/dashboard')->json('data.upcoming_sessions.0.link'))->toBe('https://meet.example.com/live')
        ->and($this->getJson("/api/v1/student/learn/items/{$item->id}")->json('data.session.link'))->toBe('https://meet.example.com/live');
});

/* ---- attendance ---- */

test('past sessions show my own attendance: present, absent, or not recorded', function (): void {
    $other = userWithRole('student', ['email' => 'bola@gmail.com']);
    $otherEnrolment = schedEnrolment($other, $this->cohort);

    $present = schedSession($this->cohort, '2026-03-02 09:00:00', ['title' => 'Present day']);
    $absent = schedSession($this->cohort, '2026-03-03 09:00:00', ['title' => 'Absent day']);
    $unmarked = schedSession($this->cohort, '2026-03-04 09:00:00', ['title' => 'Marked for others only']);
    $never = schedSession($this->cohort, '2026-03-05 09:00:00', ['title' => 'Nobody marked']);

    SessionAttendance::query()->create(['class_session_id' => $present->id, 'enrolment_id' => $this->enrolment->id, 'present' => true]);
    SessionAttendance::query()->create(['class_session_id' => $present->id, 'enrolment_id' => $otherEnrolment->id, 'present' => false]);
    SessionAttendance::query()->create(['class_session_id' => $absent->id, 'enrolment_id' => $this->enrolment->id, 'present' => false]);
    SessionAttendance::query()->create(['class_session_id' => $unmarked->id, 'enrolment_id' => $otherEnrolment->id, 'present' => true]);
    schedSession($this->cohort, '2026-03-12 09:00:00', ['title' => 'Next week']);

    $rows = collect($this->getJson('/api/v1/student/schedule/past')->assertOk()->json('data'))->pluck('attendance', 'title')->all();

    expect($rows)->toBe([
        'Nobody marked' => 'not_recorded',
        'Marked for others only' => 'absent',
        'Absent day' => 'absent',
        'Present day' => 'present',
    ]);

    // Upcoming sessions carry no attendance, and nothing says how anyone else did.
    $upcoming = $this->getJson('/api/v1/student/schedule/upcoming')->assertOk();
    expect($upcoming->json('data.0.attendance'))->toBeNull();
    expect(json_encode($this->getJson('/api/v1/student/schedule/past')->json()))->not->toContain('bola')->not->toContain($otherEnrolment->id);

    $this->getJson("/api/v1/student/schedule/sessions/{$present->id}")->assertJsonPath('data.attendance', 'present');
});

test('the attendance summary counts like certificates: sessions where attendance was taken', function (): void {
    foreach ([['2026-03-02', true], ['2026-03-03', true], ['2026-03-04', false]] as [$day, $isPresent]) {
        $session = schedSession($this->cohort, "{$day} 09:00:00");
        SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $this->enrolment->id, 'present' => $isPresent]);
    }
    schedSession($this->cohort, '2026-03-05 09:00:00');
    schedSession($this->otherCohort, '2026-03-06 09:00:00');

    $summary = $this->getJson('/api/v1/student/schedule/attendance-summary')->assertOk()->json('data.cohorts');

    expect($summary)->toHaveCount(1)
        ->and($summary[0])->toMatchArray(['sessions_recorded' => 3, 'present' => 2, 'absent' => 1, 'percent' => 66.7])
        ->and($summary[0]['cohort']['name'])->toBe('Cohort A');

    // The same figure certificate eligibility works from.
    $figures = app(CertificateEligibility::class)->evaluateMany(collect([$this->enrolment->refresh()]));
    expect((float) $figures[$this->enrolment->id]['attendance_percent'])->toBe(66.7);

    // A learner with no records yet has no percentage rather than 0%.
    Sanctum::actingAs(tap(userWithRole('student', ['email' => 'new@gmail.com']), fn (User $u) => schedEnrolment($u, $this->otherCohort)));
    expect($this->getJson('/api/v1/student/schedule/attendance-summary')->json('data.cohorts.0.percent'))->toBeNull();
});

/* ---- calendar file ---- */

test('a session downloads as an .ics file with UTC times, CRLF lines and the required fields', function (): void {
    $session = schedSession($this->cohort, '2026-03-12 08:00:00', ['title' => 'HTML basics', 'location' => 'Lab 2, Yaba']);

    $response = $this->get("/api/v1/student/schedule/sessions/{$session->id}/calendar")->assertOk();
    $body = $response->getContent();

    expect($response->headers->get('Content-Type'))->toBe('text/calendar; charset=utf-8')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="html-basics-20260312.ics"')
        ->and($body)->toStartWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n")
        ->and($body)->toEndWith("END:VEVENT\r\nEND:VCALENDAR\r\n")
        ->and($body)->toContain("\r\nPRODID:-//TFN Academy//Student schedule//EN\r\n")
        ->and($body)->toContain("\r\nMETHOD:PUBLISH\r\n")
        ->and($body)->toContain("\r\nUID:{$session->id}@")
        // 09:00 in Lagos is 08:00 UTC: the file says UTC, never a local time without a zone.
        ->and($body)->toContain("\r\nDTSTART:20260312T080000Z\r\n")
        ->and($body)->toContain("\r\nDTEND:20260312T100000Z\r\n")
        ->and($body)->toContain("\r\nSUMMARY:HTML basics\r\n")
        ->and($body)->toContain("\r\nLOCATION:Lab 2\\, Yaba\r\n")
        ->and($body)->toContain("\r\nSTATUS:CONFIRMED\r\n")
        ->and($body)->toContain('Cohort: Cohort A')
        ->and($body)->toContain('Programme: Web Development');

    // Every line ends in CRLF: there is no bare line feed or carriage return anywhere.
    expect(preg_match('/(?<!\r)\n/', $body))->toBe(0)
        ->and(preg_match('/\r(?!\n)/', $body))->toBe(0)
        ->and($body)->not->toContain('TZID');
});

test('text is escaped, long lines are folded to 75 octets, and control characters are dropped', function (): void {
    $title = "Intro, Part 1; Basics \\ Tools\nSecond line\x07 ".str_repeat('é', 60).' '.str_repeat('word ', 20);
    $session = schedSession($this->cohort, '2026-03-12 08:00:00', ['title' => $title, 'location' => null]);

    $body = $this->get("/api/v1/student/schedule/sessions/{$session->id}/calendar")->assertOk()->getContent();

    foreach (explode("\r\n", rtrim($body, "\r\n")) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
    }

    // Unfolding (CRLF plus one space) restores the escaped value exactly.
    $unfolded = str_replace("\r\n ", '', $body);
    $expected = 'SUMMARY:Intro\\, Part 1\\; Basics \\\\ Tools\\nSecond line '.str_repeat('é', 60).' '.str_repeat('word ', 20);

    expect($unfolded)->toContain($expected."\r\n")
        ->and($body)->not->toContain("\x07")
        ->and(mb_check_encoding($body, 'UTF-8'))->toBeTrue();
});

test('a rescheduled session replaces the event: same UID, higher SEQUENCE', function (): void {
    $session = schedSession($this->cohort, '2026-03-12 08:00:00');
    $url = "/api/v1/student/schedule/sessions/{$session->id}/calendar";
    $read = fn (string $body, string $field): string => collect(explode("\r\n", $body))->first(fn (string $l): bool => str_starts_with($l, $field.':'));

    $before = $this->get($url)->getContent();
    $this->travel(1)->hours();
    $session->update(['starts_at' => '2026-03-12 09:00:00', 'ends_at' => '2026-03-12 11:00:00']);
    $after = $this->get($url)->getContent();

    expect($read($after, 'UID'))->toBe($read($before, 'UID'))
        ->and((int) substr($read($after, 'SEQUENCE'), 9))->toBeGreaterThan((int) substr($read($before, 'SEQUENCE'), 9))
        ->and($read($after, 'DTSTART'))->toBe('DTSTART:20260312T090000Z');
});

test('the calendar file holds the meeting link only inside its window', function (): void {
    $session = schedSession($this->cohort, '2026-03-10 14:00:00', ['mode' => SessionMode::Online, 'location' => null, 'link' => 'https://meet.example.com/room-9']);
    $url = "/api/v1/student/schedule/sessions/{$session->id}/calendar";

    $early = $this->get($url)->assertOk()->getContent();
    expect($early)->not->toContain('meet.example.com')->not->toContain("\r\nURL:")
        ->and($early)->toContain('LOCATION:Online')
        ->and($early)->toContain('appears in the TFN Academy app');

    $this->travelTo(Carbon::parse('2026-03-10 13:30:00', 'UTC'));
    $open = $this->get($url)->assertOk()->getContent();
    expect($open)->toContain("\r\nURL:https://meet.example.com/room-9\r\n")
        ->and(str_replace("\r\n ", '', $open))->toContain('Join: https://meet.example.com/room-9')
        ->and($open)->toContain('LOCATION:https://meet.example.com/room-9');
});

/* ---- the subscription feed ---- */

test('the feed is off until the learner makes it, and the secret is shown once and stored only as a hash', function (): void {
    $this->getJson('/api/v1/student/schedule/feed')->assertOk()->assertJsonPath('data.enabled', false);

    $created = $this->postJson('/api/v1/student/schedule/feed')->assertCreated();
    $url = $created->json('data.url');

    expect($url)->toMatch('~/api/v1/student/schedule/feeds/[A-Za-z0-9_-]{43}\.ics$~');
    $token = basename(parse_url($url, PHP_URL_PATH), '.ics');

    $row = CalendarFeedToken::query()->firstOrFail();
    expect($row->token_hash)->toBe(hash('sha256', $token))
        ->and(json_encode(DB::table('calendar_feed_tokens')->get()))->not->toContain($token);

    $status = $this->getJson('/api/v1/student/schedule/feed')->assertOk();
    expect($status->json('data.enabled'))->toBeTrue()
        ->and($status->getContent())->not->toContain($token)->not->toContain($url);

    $log = AuditLog::query()->where('action', 'schedule.feed_created')->firstOrFail();
    expect($log->actor_id)->toBe($this->student->id)->and(json_encode($log->metadata))->not->toContain($token);
});

test('the feed holds only my sessions, never meeting links, and is not cached', function (): void {
    schedSession($this->cohort, '2026-03-10 14:00:00', ['title' => 'Online class', 'mode' => SessionMode::Online, 'location' => null, 'link' => 'https://meet.example.com/secret-room']);
    schedSession($this->cohort, '2026-03-13 09:00:00', ['title' => 'Lab class', 'location' => 'Lab 2']);
    schedSession($this->otherCohort, '2026-03-11 09:00:00', ['title' => 'Someone else\'s class']);
    schedSession($this->cohort, '2026-01-01 09:00:00', ['title' => 'Ancient class']);

    $url = $this->postJson('/api/v1/student/schedule/feed')->json('data.url');

    // Even inside the link window, nothing in the feed carries the link.
    $this->travelTo(Carbon::parse('2026-03-10 13:45:00', 'UTC'));
    app('auth')->forgetGuards();
    $response = $this->get($url)->assertOk();
    $body = $response->getContent();

    expect($body)->toContain('SUMMARY:Online class')->toContain('SUMMARY:Lab class')
        ->and($body)->not->toContain("Someone else's")->not->toContain('Ancient class')
        ->and($body)->not->toContain('meet.example.com')->not->toContain('secret-room')->not->toContain("\r\nURL:")
        ->and($body)->not->toContain('Ada')->not->toContain('ada@gmail.com')
        ->and($body)->toContain("\r\nX-WR-CALNAME:TFN Academy classes\r\n")
        ->and(preg_match('/(?<!\r)\n/', $body))->toBe(0)
        ->and($response->headers->get('Content-Type'))->toBe('text/calendar; charset=utf-8')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});

test('asking again replaces the secret: the old URL dies at once', function (): void {
    $first = $this->postJson('/api/v1/student/schedule/feed')->assertCreated()->json('data.url');
    $second = $this->postJson('/api/v1/student/schedule/feed')->assertOk()->json('data.url');

    expect($second)->not->toBe($first)->and(CalendarFeedToken::query()->count())->toBe(1);

    $this->get($first)->assertNotFound();
    $this->get($second)->assertOk();
    expect(AuditLog::query()->where('action', 'schedule.feed_rotated')->count())->toBe(1);
});

test('turning the feed off kills the URL, and doing it twice is fine', function (): void {
    $url = $this->postJson('/api/v1/student/schedule/feed')->json('data.url');
    $this->get($url)->assertOk();

    $this->deleteJson('/api/v1/student/schedule/feed')->assertNoContent();
    $this->deleteJson('/api/v1/student/schedule/feed')->assertNoContent();

    $this->get($url)->assertNotFound();
    $this->getJson('/api/v1/student/schedule/feed')->assertJsonPath('data.enabled', false);
    expect(AuditLog::query()->where('action', 'schedule.feed_revoked')->count())->toBe(1);
});

test('the feed answers the same 404 for a wrong secret, a bad shape, a deactivated account and lost access', function (): void {
    $url = $this->postJson('/api/v1/student/schedule/feed')->json('data.url');
    $token = basename(parse_url($url, PHP_URL_PATH), '.ics');
    $path = '/api/v1/student/schedule/feeds/';

    $wrong = $this->get($path.str_repeat('a', 43).'.ics')->assertNotFound();
    $this->get($path.'short.ics')->assertNotFound();
    $this->get($path.$token.'x.ics')->assertNotFound();
    expect($this->get($path.'short.ics')->getContent())->toBe($wrong->getContent());

    $this->get($url)->assertOk();

    $this->student->forceFill(['must_change_password' => true])->save();
    $this->get($url)->assertNotFound();
    $this->student->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    $this->get($url)->assertNotFound();
    $this->student->forceFill(['is_active' => true])->save();
    $this->get($url)->assertOk();

    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo('student-schedule.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->get($url)->assertNotFound();
});

test('the feed is throttled per secret', function (): void {
    $url = $this->postJson('/api/v1/student/schedule/feed')->json('data.url');

    foreach (range(1, 20) as $n) {
        $this->get($url)->assertOk();
    }

    $this->get($url)->assertStatus(429);
});

test('the feed records when it was last fetched, at most once an hour', function (): void {
    $url = $this->postJson('/api/v1/student/schedule/feed')->json('data.url');
    expect(CalendarFeedToken::query()->first()->last_used_at)->toBeNull();

    $this->get($url)->assertOk();
    $first = CalendarFeedToken::query()->first()->last_used_at;
    expect($first)->not->toBeNull();

    $this->travel(10)->minutes();
    $this->get($url)->assertOk();
    expect(CalendarFeedToken::query()->first()->last_used_at->equalTo($first))->toBeTrue();

    $this->travel(61)->minutes();
    $this->get($url)->assertOk();
    expect(CalendarFeedToken::query()->first()->last_used_at->greaterThan($first))->toBeTrue();
});

test('one learner cannot read or end another learner\'s feed', function (): void {
    $url = $this->postJson('/api/v1/student/schedule/feed')->json('data.url');

    $other = userWithRole('student', ['email' => 'bola@gmail.com']);
    schedEnrolment($other, $this->otherCohort);
    Sanctum::actingAs($other);

    $this->getJson('/api/v1/student/schedule/feed')->assertJsonPath('data.enabled', false);
    $this->deleteJson('/api/v1/student/schedule/feed')->assertNoContent();
    $this->postJson('/api/v1/student/schedule/feed')->assertCreated();

    // Ada's feed is untouched, and Bola's feed has only Bola's cohort.
    expect(CalendarFeedToken::query()->count())->toBe(2);
    $this->get($url)->assertOk();
});

/* ---- access ---- */

test('guests get 401, other roles 403, a pending password change and a deactivated account are blocked', function (): void {
    $session = schedSession($this->cohort, '2026-03-11 09:00:00');
    $routes = [
        ['GET', '/api/v1/student/schedule/upcoming'],
        ['GET', '/api/v1/student/schedule/past'],
        ['GET', '/api/v1/student/schedule/attendance-summary'],
        ['GET', "/api/v1/student/schedule/sessions/{$session->id}"],
        ['GET', "/api/v1/student/schedule/sessions/{$session->id}/calendar"],
        ['GET', '/api/v1/student/schedule/feed'],
        ['POST', '/api/v1/student/schedule/feed'],
        ['DELETE', '/api/v1/student/schedule/feed'],
    ];

    app('auth')->forgetGuards();
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    foreach (['instructor', 'admissions-officer'] as $role) {
        Sanctum::actingAs(userWithRole($role));

        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
    }

    $this->student->forceFill(['must_change_password' => true])->save();
    Sanctum::actingAs($this->student);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    $this->student->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    Sanctum::actingAs($this->student);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
    }
});

test('the schedule needs its own permission', function (): void {
    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo('student-schedule.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Sanctum::actingAs(User::query()->findOrFail($this->student->id));

    $this->getJson('/api/v1/student/schedule/upcoming')->assertForbidden();
    $this->postJson('/api/v1/student/schedule/feed')->assertForbidden();
    // Other student screens are unaffected.
    $this->getJson('/api/v1/student/dashboard')->assertOk();
});
