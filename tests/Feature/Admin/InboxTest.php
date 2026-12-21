<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\InboxAction;
use App\Enums\InboxStatus;
use App\Enums\InboxType;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\AptitudeQuestion;
use App\Models\CareerApplication;
use App\Models\Cohort;
use App\Models\ConsultationRequest;
use App\Models\ContactMessage;
use App\Models\CorporateRequest;
use App\Models\Enrolment;
use App\Models\HubBooking;
use App\Models\InboxRequest;
use App\Models\KidsRegistration;
use App\Models\Payment;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\SeatReservation;
use App\Notifications\ApplicationApprovedNotification;
use App\Notifications\NewInboxRequestNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

const INBOX = '/api/v1/admin/requests';

beforeEach(function (): void {
    $this->seed(SettingSeeder::class);
});

/**
 * A fresh submission of the given type, as the public form would leave it.
 */
function submission(string $type, array $attributes = []): Model
{
    return match ($type) {
        'application' => Application::factory()->create([
            'cohort_id' => $cohort = Cohort::factory()->create(['seats_total' => 3]),
            'programme_id' => $cohort->programme_id,
            ...$attributes,
        ]),
        'scholarship' => tap(
            Application::factory()->scholarship()->create($attributes),
            fn (Application $a) => ScholarshipApplicationDetail::factory()->withFinancialCircumstances()->create(['application_id' => $a->id]),
        ),
        'consultation' => ConsultationRequest::factory()->create($attributes),
        'proposal' => CorporateRequest::factory()->create($attributes),
        'contact' => ContactMessage::factory()->create($attributes),
        'career' => CareerApplication::factory()->create($attributes),
        'hub' => HubBooking::factory()->create($attributes),
        'kids' => KidsRegistration::factory()->create($attributes),
    };
}

function inboxFor(Model $source): InboxRequest
{
    return InboxRequest::query()->where('source_id', $source->getKey())->firstOrFail();
}

// ── feeding the inbox ───────────────────────────────────────────────────────

test('every kind of submission becomes a new inbox request with a request-received entry', function (string $type): void {
    Notification::fake();
    $source = submission($type);
    $request = inboxFor($source);

    expect($request->type)->toBe(InboxType::from($type))
        ->and($request->status)->toBe(InboxStatus::New)
        ->and($request->reference)->toBe($source->getAttribute('reference'))
        ->and($request->source->is($source))->toBeTrue()
        ->and(auditCount('request.received'))->toBe(1);
})->with(array_map(fn (InboxType $t): string => $t->value, InboxType::cases()));

test('the payload never copies sensitive fields', function (): void {
    $application = submission('scholarship', ['consent_ip' => '203.0.113.9']);
    $stored = (string) DB::table('inbox_requests')->where('source_id', $application->id)->value('payload');

    expect($stored)->not->toContain('203.0.113.9')
        ->not->toContain($application->status_token_hash)
        ->not->toContain('financial')
        ->not->toContain('document');

    $career = submission('career', ['cv_path' => 'careers/secret.pdf']);

    expect(inboxFor($career)->payload)->toHaveKey('has_cv', true)
        ->and((string) json_encode(inboxFor($career)->payload))->not->toContain('secret.pdf');
});

test('staff who can view the type get an in-app notification and others do not', function (): void {
    Notification::fake();
    $hr = userWithRole('hr-manager');
    $finance = userWithRole('finance-officer');
    $inactive = userWithRole('hr-manager', ['is_active' => false]);

    submission('career');

    Notification::assertSentTo($hr, NewInboxRequestNotification::class);
    Notification::assertNotSentTo([$finance, $inactive], NewInboxRequestNotification::class);
});

test('the notification appears in the staff notification list', function (): void {
    $hr = actingAsRole('hr-manager');
    submission('career', ['name' => 'Emeka Obi']);

    $this->getJson('/api/v1/admin/notifications')->assertOk()
        ->assertJsonPath('data.0.payload.request_type', 'career')
        ->assertJsonPath('meta.unread_count', 1);
    expect($hr->notifications()->count())->toBe(1);
});

test('an inbox failure never fails the submission', function (): void {
    InboxRequest::creating(static fn () => throw new RuntimeException('inbox unavailable'));

    expect(submission('contact')->exists)->toBeTrue()
        ->and(InboxRequest::query()->count())->toBe(0);
});

test('status follows the original record when it changes elsewhere', function (): void {
    $application = submission('application');

    $application->update(['status' => ApplicationStatus::AwaitingPayment]);
    expect(inboxFor($application)->status)->toBe(InboxStatus::Resolved)
        ->and(inboxFor($application)->resolved_at)->not->toBeNull();

    $application->delete();
    expect(InboxRequest::query()->count())->toBe(0);
});

test('backfill adds missing rows once, keeping dates, status and owner, without notifications', function (): void {
    $owner = userWithRole('support');
    $this->travelTo(CarbonImmutable::parse('2026-01-05 08:00:00', 'UTC'));
    $contact = submission('contact', ['status' => 'replied', 'assigned_to' => $owner->id]);
    submission('hub');
    InboxRequest::query()->forceDelete();
    $this->travelBack();
    Notification::fake();

    $this->artisan('inbox:backfill --dry-run')->expectsOutputToContain('Would add 2')->assertSuccessful();
    expect(InboxRequest::query()->count())->toBe(0);

    $this->artisan('inbox:backfill')->expectsOutputToContain('Added 2')->assertSuccessful();
    $this->artisan('inbox:backfill')->expectsOutputToContain('Added 0')->assertSuccessful();

    $row = inboxFor($contact);

    expect($row->status)->toBe(InboxStatus::Resolved)
        ->and($row->owner_id)->toBe($owner->id)
        ->and($row->created_at?->toDateString())->toBe('2026-01-05');
    Notification::assertNothingSent();
});

// ── list and show ───────────────────────────────────────────────────────────

test('list searches, filters, sorts and paginates', function (): void {
    $owner = userWithRole('support');
    actingAsSuperAdmin();

    $this->travelTo(CarbonImmutable::parse('2026-11-01 08:00:00', 'UTC'));
    $contact = submission('contact', ['name' => 'Amaka Obi', 'email' => 'amaka@example.com', 'phone' => '08030000001']);
    inboxFor($contact)->update(['owner_id' => $owner->id]);
    $this->travelTo(CarbonImmutable::parse('2026-11-20 08:00:00', 'UTC'));
    $career = submission('career', ['name' => 'Zed Eze', 'status' => 'reviewed']);

    $names = fn (string $query): array => $this->getJson(INBOX.'?'.$query)->assertOk()->json('data.*.name');

    expect($names('q=Amaka'))->toBe(['Amaka Obi'])
        ->and($names('q=amaka@'))->toBe(['Amaka Obi'])
        ->and($names('q=08030000001'))->toBe(['Amaka Obi'])
        ->and($names('q='.$career->reference))->toBe(['Zed Eze'])
        ->and($names('filter[type]=career'))->toBe(['Zed Eze'])
        ->and($names('filter[type]=career,contact'))->toHaveCount(2)
        ->and($names('filter[status]=in_progress'))->toBe(['Zed Eze'])
        ->and($names("filter[owner_id]={$owner->id}"))->toBe(['Amaka Obi'])
        ->and($names('filter[owner_id]=none'))->toBe(['Zed Eze'])
        ->and($names('filter[from]=2026-11-10'))->toBe(['Zed Eze'])
        ->and($names('filter[to]=2026-11-10'))->toBe(['Amaka Obi'])
        ->and($names('sort=name'))->toBe(['Amaka Obi', 'Zed Eze'])
        ->and($names('sort=created_at'))->toBe(['Amaka Obi', 'Zed Eze'])
        ->and($names('sort=-updated_at')[0])->toBe('Zed Eze')
        ->and($names('sort=status'))->toBe(['Zed Eze', 'Amaka Obi'])
        ->and($names('per_page=1&page=2'))->toHaveCount(1);

    $this->getJson(INBOX.'?sort=email')->assertUnprocessable();
    $this->getJson(INBOX.'?filter[payload]=x')->assertUnprocessable();
    $this->getJson(INBOX.'?per_page=101')->assertUnprocessable();
});

test('each role sees only its own types', function (string $role, array $types): void {
    foreach (InboxType::cases() as $type) {
        submission($type->value);
    }

    actingAsRole($role);

    $seen = $this->getJson(INBOX.'?per_page=100')->assertOk()->json('data.*.type');
    sort($seen);
    sort($types);

    expect(array_values(array_unique($seen)))->toBe($types);
})->with([
    ['hr-manager', ['career']],
    ['hub-manager', ['hub']],
    ['business-development', ['consultation', 'proposal']],
    ['support', ['application', 'contact']],
]);

test('staff with no inbox permission are refused, and other types are closed to them', function (): void {
    $hub = inboxFor(submission('hub'));

    actingAsRole('content-manager');
    $this->getJson(INBOX)->assertForbidden();

    actingAsRole('hr-manager');
    $this->getJson(INBOX."/{$hub->id}")->assertForbidden();
    $this->getJson(INBOX.'/'.fake()->uuid())->assertNotFound();
    $this->getJson(INBOX.'/not-a-uuid')->assertNotFound();
});

test('show returns details, available actions, and the linked award without sensitive text', function (): void {
    actingAsRole('admissions-officer');
    $application = submission('scholarship');

    $response = $this->getJson(INBOX.'/'.inboxFor($application)->id)->assertOk()
        ->assertJsonPath('data.source_status', 'submitted')
        ->assertJsonPath('data.available_actions', ['send-test', 'decline'])
        ->assertJsonPath('data.award.has_financial_circumstances', true)
        ->assertJsonPath('data.award.decision', 'pending')
        ->assertJsonPath('data.enrolment', null);

    expect($response->getContent())->not->toContain($application->scholarshipDetail->financial_circumstances);
});

// ── status, owner, notes ────────────────────────────────────────────────────

test('status, owner and notes change the request and are audited', function (): void {
    $actor = actingAsRole('support');
    $contact = submission('contact');
    $url = INBOX.'/'.inboxFor($contact)->id;

    $this->patchJson("{$url}/status", ['status' => 'in_progress'])->assertOk()->assertJsonPath('data.status', 'in_progress');
    $this->patchJson("{$url}/status", ['status' => 'done'])->assertUnprocessable();

    $this->getJson("{$url}/owners")->assertOk()->assertJsonFragment(['id' => $actor->id]);
    $this->putJson("{$url}/owner", ['owner_id' => $actor->id])->assertOk()->assertJsonPath('data.owner.id', $actor->id);
    expect($contact->fresh()->assigned_to)->toBe($actor->id);

    $this->putJson("{$url}/owner", ['owner_id' => userWithRole('hr-manager')->id])->assertJsonValidationErrors(['owner_id']);
    $this->putJson("{$url}/owner", [])->assertJsonValidationErrors(['owner_id']);
    $this->putJson("{$url}/owner", ['owner_id' => null])->assertOk()->assertJsonPath('data.owner', null);

    $this->postJson("{$url}/notes", ['body' => 'Called back, no answer.'])->assertCreated()->assertJsonPath('data.author', $actor->name);
    $this->postJson("{$url}/notes", ['body' => ''])->assertJsonValidationErrors(['body']);
    $this->getJson($url)->assertJsonPath('data.notes.0.body', 'Called back, no answer.');

    expect(auditCount('request.status_changed', $actor->id))->toBe(1)
        ->and(auditCount('request.assigned', $actor->id))->toBe(2)
        ->and(auditCount('request.note_added', $actor->id))->toBe(1)
        ->and(DB::table('audit_logs')->where('metadata', 'like', '%no answer%')->count())->toBe(0);
});

test('view-only staff cannot change a request', function (): void {
    $url = INBOX.'/'.inboxFor(submission('application'))->id;
    actingAsRole('support');

    $this->getJson($url)->assertOk()->assertJsonPath('data.available_actions', []);
    $this->patchJson("{$url}/status", ['status' => 'resolved'])->assertForbidden();
    $this->putJson("{$url}/owner", ['owner_id' => null])->assertForbidden();
    $this->postJson("{$url}/notes", ['body' => 'x'])->assertForbidden();
    $this->postJson("{$url}/actions/approve")->assertForbidden();
    $this->getJson("{$url}/owners")->assertForbidden();
});

// ── type / action matrix ────────────────────────────────────────────────────

dataset('type and action', function (): iterable {
    foreach (InboxType::cases() as $type) {
        foreach (InboxAction::cases() as $action) {
            yield "{$type->value} {$action->value}" => [$type->value, $action->value];
        }
    }
});

test('each action works only on its own type', function (string $type, string $action): void {
    Notification::fake();
    AptitudeQuestion::factory()->create(); // the aptitude test must have questions before it can be sent
    actingAsSuperAdmin();
    $request = inboxFor(submission($type));

    $expected = [
        'application' => ['approve' => ['awaiting_payment', 'resolved'], 'decline' => ['rejected', 'resolved']],
        'scholarship' => ['send-test' => ['assessment_pending', 'in_progress'], 'decline' => ['declined', 'resolved']],
        'consultation' => ['mark-proposal-sent' => ['proposal_sent', 'resolved']],
        'proposal' => ['mark-proposal-sent' => ['proposal_sent', 'resolved']],
        'contact' => ['mark-replied' => ['replied', 'resolved']],
        'career' => ['shortlist' => ['shortlisted', 'in_progress'], 'reject' => ['rejected', 'resolved']],
        'hub' => ['confirm' => ['confirmed', 'resolved'], 'decline' => ['cancelled', 'resolved']],
        'kids' => ['waitlist' => ['waitlisted', 'resolved']],
    ][$type][$action] ?? null;

    $response = $this->postJson(INBOX."/{$request->id}/actions/{$action}");

    if ($expected === null) {
        $response->assertUnprocessable()->assertJsonValidationErrors(['action']);
        expect($request->fresh()->status)->toBe(InboxStatus::New);

        return;
    }

    $response->assertOk()
        ->assertJsonPath('data.source_status', $expected[0])
        ->assertJsonPath('data.status', $expected[1]);

    expect(auditCount('request.'.str_replace('-', '_', $action)))->toBe(1);

    // The same action cannot be applied twice.
    $this->postJson(INBOX."/{$request->id}/actions/{$action}")->assertStatus(409);
})->with('type and action');

test('an unknown action is rejected', function (): void {
    actingAsSuperAdmin();

    $this->postJson(INBOX.'/'.inboxFor(submission('contact'))->id.'/actions/explode')->assertUnprocessable();
});

// ── action effects ──────────────────────────────────────────────────────────

test('approving holds a seat, links the enrolment and emails the applicant', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $this->travelTo(CarbonImmutable::parse('2026-11-20 08:00:00', 'UTC'));
    $application = submission('application');

    $this->postJson(INBOX.'/'.inboxFor($application)->id.'/actions/approve')->assertOk()
        ->assertJsonPath('data.enrolment.status', 'awaiting_payment');

    $hold = SeatReservation::query()->where('application_id', $application->id)->firstOrFail();

    expect($hold->status)->toBe(SeatReservationStatus::Held)
        ->and($hold->expires_at?->toIso8601String())->toBe('2026-11-20T08:30:00+00:00')
        ->and(Cohort::query()->findOrFail($hold->cohort_id)->seats_reserved)->toBe(1);
    Notification::assertSentTo($application, ApplicationApprovedNotification::class);

    $this->travel(31)->minutes();
    $this->artisan('enrolments:expire-holds')->assertSuccessful();
    expect(Cohort::query()->findOrFail($hold->cohort_id)->seats_reserved)->toBe(0);
});

test('approving into a full cohort changes nothing', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $application = submission('application');
    Cohort::query()->findOrFail($application->cohort_id)->update(['seats_taken' => 3]);

    $this->postJson(INBOX.'/'.inboxFor($application)->id.'/actions/approve')->assertStatus(409);

    expect($application->fresh()->status)->toBe(ApplicationStatus::Submitted)
        ->and(inboxFor($application)->status)->toBe(InboxStatus::New);
    Notification::assertNotSentTo($application, ApplicationApprovedNotification::class);
});

test('declining releases the seat, expires the unpaid attempt and withdraws the enrolment', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $application = submission('application');
    $this->postJson("/api/v1/applications/{$application->reference}/payments", ['method' => 'transfer'])->assertCreated();

    // Starting to pay already resolved it; declining is still possible while unpaid.
    $this->postJson(INBOX.'/'.inboxFor($application)->id.'/actions/decline', ['note' => 'Duplicate'])->assertOk();

    expect($application->fresh()->status)->toBe(ApplicationStatus::Rejected)
        ->and(Payment::query()->where('application_id', $application->id)->first()->status)->toBe(PaymentStatus::Expired)
        ->and(Cohort::query()->findOrFail($application->cohort_id)->seats_reserved)->toBe(0)
        ->and(Enrolment::query()->where('application_id', $application->id)->first()->status)->toBe(EnrolmentStatus::Withdrawn);
});

test('an application with reported money cannot be declined', function (): void {
    actingAsRole('admissions-officer');
    $application = submission('application', ['status' => 'awaiting_payment']);
    Payment::factory()->transfer()->create(['application_id' => $application->id, 'status' => PaymentStatus::AwaitingVerification]);

    $this->postJson(INBOX.'/'.inboxFor($application)->id.'/actions/decline')->assertStatus(409);
});

test('replies and hub decisions record who and when', function (): void {
    $actor = actingAsSuperAdmin();
    $contact = submission('contact');
    $booking = submission('hub');

    $this->postJson(INBOX.'/'.inboxFor($contact)->id.'/actions/mark-replied', ['note' => 'Sent the brochure'])->assertOk();
    $this->postJson(INBOX.'/'.inboxFor($booking)->id.'/actions/confirm')->assertOk();

    expect($contact->fresh()->replied_by)->toBe($actor->id)
        ->and($contact->fresh()->reply_note)->toBe('Sent the brochure')
        ->and($booking->fresh()->confirmed_by)->toBe($actor->id)
        ->and($booking->fresh()->confirmed_at)->not->toBeNull();
});

test('a scholarship decision made in the scholarship pipeline resolves the inbox request', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $application = submission('scholarship', ['scholarship_id' => Scholarship::factory()->create()->id]);

    $this->postJson("/api/v1/admin/scholarship-applications/{$application->id}/decline")->assertOk();

    expect(inboxFor($application)->status)->toBe(InboxStatus::Resolved);
});

// ── career CV ───────────────────────────────────────────────────────────────

test('a career request with a CV links to it and staff can download it', function (): void {
    Storage::fake((string) config('filesystems.default'));
    Storage::disk((string) config('filesystems.default'))->put('careers/cvs/abc.pdf', 'cv-content');
    $request = inboxFor(submission('career', ['cv_path' => 'careers/cvs/abc.pdf']));
    actingAsRole('hr-manager');

    $url = $this->getJson(INBOX."/{$request->id}")->assertOk()->json('data.payload.cv_url');

    expect($url)->toEndWith(INBOX."/{$request->id}/cv");

    $response = $this->get($url)->assertOk()->assertDownload("{$request->reference}-cv.pdf");

    expect($response->streamedContent())->toBe('cv-content')
        ->and(auditCount('request.cv_downloaded'))->toBe(1);
});

test('there is no CV link or download without a CV', function (): void {
    Storage::fake((string) config('filesystems.default'));
    $without = inboxFor(submission('career'));
    $missingFile = inboxFor(submission('career', ['cv_path' => 'careers/cvs/gone.pdf']));
    $contact = inboxFor(submission('contact'));
    actingAsRole('super-admin');

    $this->getJson(INBOX."/{$without->id}")->assertOk()->assertJsonMissingPath('data.payload.cv_url');

    foreach ([$without, $missingFile, $contact] as $request) {
        $this->getJson(INBOX."/{$request->id}/cv")->assertNotFound();
    }

    expect(auditCount('request.cv_downloaded'))->toBe(0);
});

test('a CV download needs a token and the career view permission', function (): void {
    $request = inboxFor(submission('career', ['cv_path' => 'careers/cvs/abc.pdf']));

    $this->getJson(INBOX."/{$request->id}/cv")->assertUnauthorized();

    actingAsRole('finance-officer');
    $this->getJson(INBOX."/{$request->id}/cv")->assertForbidden();
});
