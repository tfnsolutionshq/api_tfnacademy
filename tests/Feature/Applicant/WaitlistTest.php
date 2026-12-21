<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\WaitlistEntry;
use App\Notifications\AdmissionsNewWaitlistEntryNotification;
use App\Notifications\ApplicantWaitlistNotification;
use Database\Seeders\LookupOptionSeeder;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;

const WAITLIST = '/api/v1/applicant/waitlist';

beforeEach(function (): void {
    Notification::fake();
    $this->seed(LookupOptionSeeder::class);
    $this->programme = Programme::factory()->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function waitlistPayload(Programme $programme, array $overrides = []): array
{
    return [
        'programme_slug' => $programme->slug,
        'name' => 'Ada Obi',
        'gender' => 'Female',
        'dob' => '2000-01-15',
        'email' => 'Ada.Obi@gmail.com',
        'phone' => '0803 123 4567',
        'state' => 'Lagos',
        'environment' => 'inperson',
        'consent' => true,
        ...$overrides,
    ];
}

test('anyone can join without an account, address, education, status or payment', function (): void {
    $this->postJson(WAITLIST, waitlistPayload($this->programme))
        ->assertCreated()
        ->assertExactJson(['data' => [
            'message' => 'You are on the waitlist.',
            'programme' => ['name' => $this->programme->name, 'slug' => $this->programme->slug],
        ]]);

    $entry = WaitlistEntry::query()->sole();
    expect($entry->email)->toBe('ada.obi@gmail.com')
        ->and($entry->phone)->toBe('+2348031234567')
        ->and($entry->whatsapp)->toBe('+2348031234567');

    $audit = AuditLog::query()->where('action', 'waitlist.joined')->sole();
    expect($audit->actor_id)->toBeNull()
        ->and(json_encode($audit->metadata))->not->toContain('ada');

    Notification::assertSentTo($entry, ApplicantWaitlistNotification::class);
    Notification::assertSentOnDemand(AdmissionsNewWaitlistEntryNotification::class);
});

test('a repeat answers the same and changes and sends nothing', function (): void {
    $first = $this->postJson(WAITLIST, waitlistPayload($this->programme))->assertCreated();
    $again = $this->postJson(WAITLIST, waitlistPayload($this->programme, ['name' => 'Someone Else', 'email' => 'ada.obi@gmail.com']))->assertCreated();

    expect($again->getContent())->toBe($first->getContent())
        ->and(WaitlistEntry::query()->sole()->name)->toBe('Ada Obi')
        ->and(auditCount('waitlist.joined'))->toBe(1);
    Notification::assertSentTimes(ApplicantWaitlistNotification::class, 1);
});

test('the same email can wait for two programmes', function (): void {
    $this->postJson(WAITLIST, waitlistPayload($this->programme))->assertCreated();
    $this->postJson(WAITLIST, waitlistPayload(Programme::factory()->create()))->assertCreated();

    expect(WaitlistEntry::query()->count())->toBe(2);
});

test('validation', function (array $overrides, string $field): void {
    $this->postJson(WAITLIST, waitlistPayload($this->programme, $overrides))
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(WaitlistEntry::query()->count())->toBe(0);
})->with([
    'unknown programme' => [['programme_slug' => 'nope'], 'programme_slug'],
    'one-word name' => [['name' => 'Ada'], 'name'],
    'bad email' => [['email' => 'nope'], 'email'],
    'bad phone' => [['phone' => '123'], 'phone'],
    'state too long' => [['state' => str_repeat('a', 101)], 'state'],
    'unknown environment' => [['environment' => 'moon'], 'environment'],
    'no consent' => [['consent' => false], 'consent'],
    'honeypot filled' => [['website' => 'spam'], 'website'],
]);

test('under-18s need a guardian and two-level programmes need a starting point', function (): void {
    ProgrammeLevel::factory()->count(2)->sequence(['sort_order' => 1, 'kind' => 'Beginner'], ['sort_order' => 2, 'kind' => 'Advanced'])->create(['programme_id' => $this->programme->id]);

    $this->postJson(WAITLIST, waitlistPayload($this->programme, ['dob' => now()->subYears(15)->toDateString()]))
        ->assertUnprocessable()->assertJsonValidationErrors(['guardian_name', 'guardian_phone', 'starting_point']);
});

test('the form is rate limited per IP', function (): void {
    foreach (range(1, 5) as $attempt) {
        $this->postJson(WAITLIST, [])->assertUnprocessable();
    }

    $this->postJson(WAITLIST, [])->assertTooManyRequests();
});

/* ---- staff list ---- */

test('staff with applications access can search, filter and sort the waitlist', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    seedRolesAndPermissions();
    $other = Programme::factory()->create();
    WaitlistEntry::factory()->create([
        'programme_id' => $this->programme->id, 'name' => 'Ada Obi', 'email' => 'ada@gmail.com',
        'state' => 'Lagos', 'created_at' => '2026-01-10 09:00:00',
    ]);
    WaitlistEntry::factory()->create([
        'programme_id' => $other->id, 'name' => 'Zed Musa', 'email' => 'zed@gmail.com', 'phone' => '+2349099999999',
        'state' => 'Enugu', 'created_at' => '2026-03-10 09:00:00',
    ]);
    actingAsRole('admissions-officer');

    $names = fn (string $query): array => $this->getJson('/api/v1/admin/waitlist'.$query)->assertOk()->json('data.*.name');

    expect($names(''))->toBe(['Zed Musa', 'Ada Obi'])
        ->and($names('?q=ada@gmail'))->toBe(['Ada Obi'])
        ->and($names('?q=99999'))->toBe(['Zed Musa'])
        ->and($names("?filter[programme_id]={$other->id}"))->toBe(['Zed Musa'])
        ->and($names('?filter[state]=Lagos'))->toBe(['Ada Obi'])
        ->and($names('?filter[environment]=inperson'))->toHaveCount(2)
        ->and($names('?filter[joined_from]=2026-02-01'))->toBe(['Zed Musa'])
        ->and($names('?filter[joined_to]=2026-02-01'))->toBe(['Ada Obi'])
        ->and($names('?sort=name'))->toBe(['Ada Obi', 'Zed Musa'])
        ->and($names('?sort=-created_at'))->toBe(['Zed Musa', 'Ada Obi'])
        ->and($names('?per_page=1&page=2'))->toBe(['Ada Obi']);

    $this->getJson('/api/v1/admin/waitlist?per_page=101')->assertUnprocessable();
    $this->getJson('/api/v1/admin/waitlist?sort=email')->assertUnprocessable();
    $this->getJson('/api/v1/admin/waitlist?filter[email]=x')->assertUnprocessable();
    expect($this->getJson('/api/v1/admin/waitlist')->json('data.0'))->not->toHaveKey('consent_ip');
});

test('the staff list is refused to guests, students and staff without applications access', function (): void {
    seedRolesAndPermissions();

    $this->getJson('/api/v1/admin/waitlist')->assertUnauthorized();

    foreach (['student', 'content-manager', 'hub-manager'] as $role) {
        actingAsRole($role);
        $this->getJson('/api/v1/admin/waitlist')->assertForbidden();
    }
});

test('remote learning is accepted on the waitlist', function (): void {
    $this->postJson(WAITLIST, waitlistPayload($this->programme, ['environment' => 'remote']))->assertCreated();

    expect(WaitlistEntry::query()->count())->toBe(1)
        ->and(WaitlistEntry::query()->first()->environment->value)->toBe('remote');
});
