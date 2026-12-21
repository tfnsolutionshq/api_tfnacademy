<?php

declare(strict_types=1);

use App\Actions\Admin\Learning\GradeSubmission;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\StartingPoint;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\AssignmentSubmission;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\ItemCompletion;
use App\Models\LevelModule;
use App\Models\MediaAsset;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\SessionAttendance;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\AssignmentGradedNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    seedRolesAndPermissions();

    $this->programme = Programme::factory()->create();
    $this->level = ProgrammeLevel::factory()->create(['programme_id' => $this->programme->id]);
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'start_date' => now()->subDays(2)->toDateString()]);
    $this->student = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->enrolment = learnEnrolment($this->student, EnrolmentStatus::Active, $this->cohort);

    Storage::disk('local')->put('learn/notes.pdf', '%PDF-1.4 test');
    $pdf = MediaAsset::query()->create(['disk' => 'local', 'path' => 'learn/notes.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 13]);

    $this->week1 = learnModule($this->level, ['name' => 'Week 1', 'sort_order' => 1, 'is_published' => true]);
    $this->week3 = learnModule($this->level, ['name' => 'Week 3', 'sort_order' => 2, 'is_published' => true, 'unlock_week' => 3]);
    $this->draftModule = learnModule($this->level, ['name' => 'Secret', 'sort_order' => 3, 'is_published' => false]);

    $this->video = ModuleItem::factory()->create(['level_module_id' => $this->week1->id, 'sort_order' => 1, 'title' => 'Intro video']);
    $this->doc = ModuleItem::factory()->document()->create(['level_module_id' => $this->week1->id, 'sort_order' => 2, 'title' => 'Notes', 'media_asset_id' => $pdf->id]);
    $this->assignment = ModuleItem::factory()->assignment(50)->create(['level_module_id' => $this->week1->id, 'sort_order' => 3, 'title' => 'Build a page']);
    $this->quiz = ModuleItem::factory()->quiz()->create(['level_module_id' => $this->week1->id, 'sort_order' => 4, 'title' => 'Quiz 1']);
    $this->draftItem = ModuleItem::factory()->draft()->create(['level_module_id' => $this->week1->id, 'sort_order' => 5, 'title' => 'Not ready']);
    $this->lockedVideo = ModuleItem::factory()->create(['level_module_id' => $this->week3->id, 'title' => 'Later video']);
    $this->hiddenVideo = ModuleItem::factory()->create(['level_module_id' => $this->draftModule->id, 'title' => 'Hidden video']);
});

/**
 * @param  array<string, mixed>  $application
 */
function learnEnrolment(User $user, EnrolmentStatus $status, ?Cohort $cohort, array $application = []): Enrolment
{
    $programme = $cohort?->programme ?? test()->programme;

    $app = Application::factory()->create([
        'programme_id' => $programme->id,
        'email' => $user->email,
        'status' => ApplicationStatus::Enrolled,
        ...$application,
    ]);

    return Enrolment::factory()->create([
        'application_id' => $app->id,
        'programme_id' => $programme->id,
        'cohort_id' => $cohort?->id,
        'user_id' => $user->id,
        'status' => $status,
        'activated_at' => in_array($status, [EnrolmentStatus::Active, EnrolmentStatus::Completed], true) ? now()->subDay() : null,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function learnModule(ProgrammeLevel $level, array $attributes = []): LevelModule
{
    return LevelModule::factory()->create(['programme_level_id' => $level->id, ...$attributes]);
}

function itemUrl(ModuleItem $item, string $suffix = ''): string
{
    return "/api/v1/student/learn/items/{$item->id}{$suffix}";
}

/** Flattens the module list response to item title => item row. */
function outline(array $json): array
{
    $items = [];

    foreach ($json['data']['levels'] as $level) {
        foreach ($level['modules'] as $module) {
            foreach ($module['items'] as $item) {
                $items[$item['title']] = $item;
            }
        }
    }

    return $items;
}

/* ---- outline ---- */

test('the outline shows published modules and items with type, duration, completed and locked flags', function (): void {
    ItemCompletion::query()->create(['enrolment_id' => $this->enrolment->id, 'module_item_id' => $this->video->id, 'completed_at' => now()]);
    Sanctum::actingAs($this->student);

    $response = $this->getJson('/api/v1/student/learn/modules')->assertOk()
        ->assertJsonPath('data.enrolment.id', $this->enrolment->id)
        ->assertJsonPath('data.cohort.id', $this->cohort->id)
        ->assertJsonCount(2, 'data.levels.0.modules')
        ->assertJsonPath('data.levels.0.modules.0.name', 'Week 1')
        ->assertJsonPath('data.levels.0.modules.0.locked', false)
        ->assertJsonPath('data.levels.0.modules.1.name', 'Week 3')
        ->assertJsonPath('data.levels.0.modules.1.locked', true);

    $items = outline($response->json());

    expect(array_keys($items))->toBe(['Intro video', 'Notes', 'Build a page', 'Quiz 1', 'Later video'])
        ->and($items['Intro video'])->toMatchArray(['type' => 'video', 'duration_minutes' => 10, 'completed' => true, 'locked' => false])
        ->and($items['Notes'])->toMatchArray(['type' => 'document', 'completed' => false, 'locked' => false])
        ->and($items['Build a page'])->toMatchArray(['type' => 'assignment', 'completed' => false])
        ->and($items['Quiz 1']['type'])->toBe('quiz')
        ->and($items['Later video'])->toMatchArray(['completed' => false, 'locked' => true]);

    // 1 of 5 published items done.
    $response->assertJsonPath('data.completion', ['completed' => 1, 'total' => 5, 'percent' => 20]);
    // Unpublished things never leak, not even by name.
    expect($response->getContent())->not->toContain('Secret')->and($response->getContent())->not->toContain('Not ready')->and($response->getContent())->not->toContain('Hidden video');
});

test('the locking rule opens a module on its week, counted from the cohort start in Lagos time', function (): void {
    Sanctum::actingAs($this->student);

    $locked = $this->getJson('/api/v1/student/learn/modules')->assertOk()->json('data.levels.0.modules.1');
    $opens = Carbon::parse($locked['opens_at'])->setTimezone('Africa/Lagos');

    // Started two days ago, so week 3 opens 14 days after the start date, at the start of that day in Lagos.
    expect($locked['locked'])->toBeTrue()
        ->and($opens->toDateString())->toBe(Carbon::parse($this->cohort->start_date->toDateString())->addWeeks(2)->toDateString())
        ->and($opens->format('H:i'))->toBe('00:00');

    $this->travelTo(now()->addWeeks(3));
    $this->getJson('/api/v1/student/learn/modules')->assertOk()
        ->assertJsonPath('data.levels.0.modules.1.locked', false)
        ->assertJsonPath('data.levels.0.modules.1.items.0.locked', false);
});

test('a module with no week is open from the first day, and a week on a cohort with no start date stays closed', function (): void {
    $this->cohort->update(['start_date' => null]);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/learn/modules')->assertOk()
        ->assertJsonPath('data.levels.0.modules.0.locked', false)
        ->assertJsonPath('data.levels.0.modules.1.locked', true)
        ->assertJsonPath('data.levels.0.modules.1.opens_at', null);
});

test('a learner who started at Advanced sees only the Advanced level, everyone else sees both', function (): void {
    $advanced = ProgrammeLevel::factory()->advanced()->create(['programme_id' => $this->programme->id]);
    learnModule($advanced, ['name' => 'Advanced week', 'is_published' => true]);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/learn/modules')->assertOk()
        ->assertJsonCount(2, 'data.levels')
        ->assertJsonPath('data.levels.0.kind', 'Beginner')
        ->assertJsonPath('data.levels.1.kind', 'Advanced');

    $this->enrolment->application->update(['starting_point' => StartingPoint::Advanced]);

    $this->getJson('/api/v1/student/learn/modules')->assertOk()
        ->assertJsonCount(1, 'data.levels')
        ->assertJsonPath('data.levels.0.kind', 'Advanced')
        ->assertJsonPath('data.levels.0.modules.0.name', 'Advanced week');
});

test('a student with no cohort gets 409 NO_ACTIVE_COHORT, and a completed student can still read', function (): void {
    $other = userWithRole('student', ['email' => 'bola@gmail.com']);
    learnEnrolment($other, EnrolmentStatus::Paid, null);
    Sanctum::actingAs($other);

    $this->getJson('/api/v1/student/learn/modules')->assertStatus(409)->assertJsonPath('code', 'NO_ACTIVE_COHORT')->assertJsonPath('state', 'awaiting_allocation');

    $this->enrolment->update(['status' => EnrolmentStatus::Completed]);
    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/student/learn/modules')->assertOk()->assertJsonPath('data.enrolment.status', 'completed');
});

/* ---- item detail ---- */

test('a video item returns its link and a document returns a signed, expiring file link', function (): void {
    Sanctum::actingAs($this->student);

    $this->getJson(itemUrl($this->video))->assertOk()
        ->assertJsonPath('data.type', 'video')
        ->assertJsonPath('data.content.kind', 'external')
        ->assertJsonPath('data.content.url', $this->video->external_url)
        ->assertJsonPath('data.can_complete', true)
        ->assertJsonPath('data.module.name', 'Week 1');

    $doc = $this->getJson(itemUrl($this->doc))->assertOk()
        ->assertJsonPath('data.content.kind', 'file')
        ->assertJsonPath('data.content.mime_type', 'application/pdf');

    $url = $doc->json('data.content.url');

    expect($url)->toContain('signature=')->and($url)->not->toContain('notes.pdf');
    // The raw storage path and disk never appear in the response.
    expect($doc->getContent())->not->toContain('learn\/notes.pdf');
});

test('the signed link downloads the file, and a tampered or expired link does not', function (): void {
    Sanctum::actingAs($this->student);
    $url = $this->getJson(itemUrl($this->doc))->json('data.content.url');

    $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get($url.'x')->assertForbidden();
    $this->get(preg_replace('/(u=)[^&]+/', '$1'.fake()->uuid(), $url))->assertForbidden();

    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
});

test('the download re-checks the account: deactivated, withdrawn, someone else, or a password change pending', function (): void {
    Sanctum::actingAs($this->student);
    $url = $this->getJson(itemUrl($this->doc))->json('data.content.url');

    $this->get($url)->assertOk();

    $this->student->forceFill(['must_change_password' => true])->save();
    $this->get($url)->assertForbidden();
    $this->student->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    $this->get($url)->assertForbidden();
    $this->student->forceFill(['is_active' => true])->save();

    $this->enrolment->update(['status' => EnrolmentStatus::Withdrawn]);
    $this->get($url)->assertForbidden();
    $this->enrolment->update(['status' => EnrolmentStatus::Active]);
    $this->get($url)->assertOk();

    // The item is unpublished after the link was issued.
    $this->doc->update(['is_published' => false]);
    $this->get($url)->assertNotFound();
    $this->doc->update(['is_published' => true]);

    // A link whose user does not own the enrolment in it is refused, even though its signature is genuine.
    $stranger = userWithRole('student', ['email' => 'bola@gmail.com']);
    $forged = URL::temporarySignedRoute('student.signed.learn.file', now()->addMinutes(5), ['item' => $this->doc->id, 'u' => $stranger->id, 'e' => $this->enrolment->id]);
    $this->get($forged)->assertForbidden();
});

test('the download is also refused once the module is locked again', function (): void {
    $pdf = MediaAsset::query()->firstOrFail();
    $lockedDoc = ModuleItem::factory()->document()->create(['level_module_id' => $this->week3->id, 'media_asset_id' => $pdf->id]);
    Sanctum::actingAs($this->student);

    $forged = URL::temporarySignedRoute('student.signed.learn.file', now()->addMinutes(5), ['item' => $lockedDoc->id, 'u' => $this->student->id, 'e' => $this->enrolment->id]);
    $this->get($forged)->assertForbidden();
});

test('unpublished items and modules, and a locked module, are refused', function (): void {
    Sanctum::actingAs($this->student);

    $missing = $this->getJson(itemUrl(new ModuleItem(['id' => fake()->uuid()])))->assertNotFound()->json();

    foreach ([$this->draftItem, $this->hiddenVideo] as $hidden) {
        $this->getJson(itemUrl($hidden))->assertNotFound()->assertExactJson($missing);
        $this->postJson(itemUrl($hidden, '/complete'))->assertNotFound();
    }

    $this->getJson(itemUrl($this->lockedVideo))->assertStatus(409)->assertJsonPath('code', 'ITEM_LOCKED')->assertJsonStructure(['opens_at']);
    $this->postJson(itemUrl($this->lockedVideo, '/complete'))->assertStatus(409)->assertJsonPath('code', 'ITEM_LOCKED');
    expect(ItemCompletion::query()->count())->toBe(0);
});

test('IDOR: another programme or cohort, and a stranger, cannot reach my items', function (): void {
    $otherProgramme = Programme::factory()->create();
    $otherLevel = ProgrammeLevel::factory()->create(['programme_id' => $otherProgramme->id]);
    $otherModule = learnModule($otherLevel, ['is_published' => true]);
    $foreign = ModuleItem::factory()->create(['level_module_id' => $otherModule->id]);
    $foreignAssignment = ModuleItem::factory()->assignment()->create(['level_module_id' => $otherModule->id]);

    $stranger = userWithRole('student', ['email' => 'bola@gmail.com']);
    $otherCohort = Cohort::factory()->create(['programme_id' => $otherProgramme->id, 'start_date' => now()->subDay()->toDateString()]);
    learnEnrolment($stranger, EnrolmentStatus::Active, $otherCohort);

    // I cannot reach another programme's items, read or write.
    Sanctum::actingAs($this->student);
    $missing = $this->getJson(itemUrl(new ModuleItem(['id' => fake()->uuid()])))->assertNotFound()->json();

    foreach ([$foreign, $foreignAssignment] as $item) {
        $this->getJson(itemUrl($item))->assertNotFound()->assertExactJson($missing);
        $this->postJson(itemUrl($item, '/complete'))->assertNotFound();
        $this->getJson(itemUrl($item, '/submission'))->assertNotFound();
        $this->putJson(itemUrl($item, '/submission'), ['notes' => 'x'])->assertNotFound();
    }

    // Naming a cohort that is not mine finds nothing either.
    $this->getJson(itemUrl($this->video).'?cohort_id='.$otherCohort->id)->assertNotFound();
    $this->getJson('/api/v1/student/learn/modules?cohort_id='.$otherCohort->id)->assertNotFound();

    // And the stranger cannot reach mine.
    Sanctum::actingAs($stranger);
    foreach ([$this->video, $this->doc, $this->assignment] as $item) {
        $this->getJson(itemUrl($item))->assertNotFound()->assertExactJson($missing);
        $this->postJson(itemUrl($item, '/complete'))->assertNotFound();
    }
    $this->getJson(itemUrl($this->assignment, '/submission'))->assertNotFound();
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'x'])->assertNotFound();
    expect(ItemCompletion::query()->count())->toBe(0)->and(AssignmentSubmission::query()->count())->toBe(0);
});

test('a student whose enrolment is not active or completed finds nothing', function (): void {
    foreach ([EnrolmentStatus::AwaitingPayment, EnrolmentStatus::Paid, EnrolmentStatus::Withdrawn] as $status) {
        $this->enrolment->update(['status' => $status]);
        Sanctum::actingAs($this->student);

        $this->getJson(itemUrl($this->video))->assertNotFound();
        $this->postJson(itemUrl($this->video, '/complete'))->assertNotFound();
    }
});

/* ---- completing ---- */

test('marking a video complete is idempotent: 201 once, 200 after, one row, one audit record', function (): void {
    Sanctum::actingAs($this->student);

    $first = $this->postJson(itemUrl($this->video, '/complete'))->assertCreated()
        ->assertJsonPath('data.completed', true)
        ->assertJsonPath('data.completion.completed', 1)
        ->assertJsonPath('data.completion.percent', 20);

    $second = $this->postJson(itemUrl($this->video, '/complete'))->assertOk();

    expect($second->json('data.completed_at'))->toBe($first->json('data.completed_at'))
        ->and(ItemCompletion::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'learn.item_completed')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'learn.item_completed')->value('actor_id'))->toBe($this->student->id);

    $this->postJson(itemUrl($this->doc, '/complete'))->assertCreated()->assertJsonPath('data.completion.percent', 40);
    $this->getJson(itemUrl($this->video))->assertOk()->assertJsonPath('data.completed', true);
});

test('assignments and quizzes cannot be ticked off, and live classes complete from attendance', function (): void {
    Sanctum::actingAs($this->student);

    $this->postJson(itemUrl($this->assignment, '/complete'))->assertStatus(409);
    $this->postJson(itemUrl($this->quiz, '/complete'))->assertStatus(409);

    $session = ClassSession::factory()->create(['cohort_id' => $this->cohort->id]);
    $live = ModuleItem::factory()->liveClass()->create(['level_module_id' => $this->week1->id, 'sort_order' => 6, 'class_session_id' => $session->id, 'title' => 'Live 1']);

    $this->postJson(itemUrl($live, '/complete'))->assertStatus(409);
    expect(outline($this->getJson('/api/v1/student/learn/modules')->json())['Live 1']['completed'])->toBeFalse();

    SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $this->enrolment->id, 'present' => true]);
    expect(outline($this->getJson('/api/v1/student/learn/modules')->json())['Live 1']['completed'])->toBeTrue();

    // A session of some other cohort never counts, even if staff attached it by mistake.
    $elsewhere = ClassSession::factory()->create(['cohort_id' => Cohort::factory()->create(['programme_id' => $this->programme->id])->id]);
    $mistake = ModuleItem::factory()->liveClass()->create(['level_module_id' => $this->week1->id, 'sort_order' => 7, 'class_session_id' => $elsewhere->id, 'title' => 'Live 2']);
    SessionAttendance::query()->create(['class_session_id' => $elsewhere->id, 'enrolment_id' => $this->enrolment->id, 'present' => true]);
    expect(outline($this->getJson('/api/v1/student/learn/modules')->json())['Live 2']['completed'])->toBeFalse();
    $this->getJson(itemUrl($mistake))->assertOk()->assertJsonPath('data.session', null);
});

test('a completed enrolment can read but not write, and a deactivated student gets 403', function (): void {
    $this->enrolment->update(['status' => EnrolmentStatus::Completed]);
    Sanctum::actingAs($this->student);

    $this->getJson(itemUrl($this->video))->assertOk()->assertJsonPath('data.can_complete', false);
    $this->postJson(itemUrl($this->video, '/complete'))->assertForbidden();
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'late work'])->assertForbidden();
    expect(ItemCompletion::query()->count())->toBe(0)->and(AssignmentSubmission::query()->count())->toBe(0);

    $this->student->forceFill(['is_active' => false])->save();
    foreach (['/api/v1/student/learn/modules', itemUrl($this->video)] as $url) {
        $this->getJson($url)->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
    }
    $this->postJson(itemUrl($this->video, '/complete'))->assertForbidden();
});

/* ---- assignments ---- */

test('an assignment is submitted with notes and a link, idempotently, and audited without its contents', function (): void {
    Sanctum::actingAs($this->student);

    $this->getJson(itemUrl($this->assignment, '/submission'))->assertOk()->assertJsonPath('data', null);

    $first = $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'Here is my page', 'link' => 'https://github.com/ada/page'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.notes', 'Here is my page')
        ->assertJsonPath('data.link', 'https://github.com/ada/page')
        ->assertJsonPath('data.is_late', false)
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.score', null);

    $repeat = $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'Here is my page', 'link' => 'https://github.com/ada/page'])->assertOk();

    expect($repeat->json('data.id'))->toBe($first->json('data.id'))
        ->and(AssignmentSubmission::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'learn.assignment_submitted')->count())->toBe(1);

    // The audit record holds no notes and no link.
    $audit = AuditLog::query()->where('action', 'learn.assignment_submitted')->firstOrFail();
    expect(json_encode($audit->metadata))->not->toContain('Here is my page')->and(json_encode($audit->metadata))->not->toContain('github');

    // Submitting counts as completing the assignment.
    $this->getJson('/api/v1/student/learn/modules')->assertOk()->assertJsonPath('data.completion.completed', 1);
});

test('a submission can be edited while it is only submitted, and is locked once graded', function (): void {
    Sanctum::actingAs($this->student);
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'v1'])->assertCreated();

    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'v2', 'link' => 'http://example.com/work'])
        ->assertOk()
        ->assertJsonPath('data.notes', 'v2')
        ->assertJsonPath('data.link', 'http://example.com/work');

    expect(AssignmentSubmission::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'learn.assignment_edited')->count())->toBe(1);

    $staff = userWithRole('admissions-officer');
    app(GradeSubmission::class)->handle($staff, AssignmentSubmission::query()->firstOrFail(), 40, 'Nice work');

    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'v3'])->assertStatus(409);
    expect(AssignmentSubmission::query()->firstOrFail()->notes)->toBe('v2');
});

test('late work is accepted and flagged', function (): void {
    $this->assignment->update(['due_at' => now()->subHour()]);
    Sanctum::actingAs($this->student);

    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'Sorry'])->assertCreated()->assertJsonPath('data.is_late', true);
});

test('links must be plain http or https addresses', function (string $link): void {
    Sanctum::actingAs($this->student);

    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'work', 'link' => $link])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['link']);

    expect(AssignmentSubmission::query()->count())->toBe(0);
})->with([
    'javascript' => 'javascript:alert(1)',
    'javascript mixed case' => 'JaVaScRiPt:alert(document.cookie)',
    'data' => 'data:text/html;base64,PHNjcmlwdD4=',
    'file' => 'file:///etc/passwd',
    'ftp' => 'ftp://example.com/file',
    'no scheme' => 'example.com/work',
    'scheme only' => 'https://',
    'credentials' => 'https://user:pass@example.com/work',
    'space' => 'https://example.com/my work',
    'newline' => "https://example.com/\njavascript:alert(1)",
    'too long' => 'https://example.com/'.str_repeat('a', 2100),
]);

test('a submission needs notes or a link, and notes have a limit', function (): void {
    Sanctum::actingAs($this->student);

    $this->putJson(itemUrl($this->assignment, '/submission'), [])->assertUnprocessable()->assertJsonValidationErrors(['notes']);
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => '   ', 'link' => ''])->assertUnprocessable();
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => str_repeat('a', 5001)])->assertUnprocessable()->assertJsonValidationErrors(['notes']);
    $this->putJson(itemUrl($this->assignment, '/submission'), ['link' => 'https://example.com/only-a-link'])->assertCreated();
});

test('only an assignment takes a submission', function (): void {
    Sanctum::actingAs($this->student);

    $this->putJson(itemUrl($this->video, '/submission'), ['notes' => 'x'])->assertNotFound();
    $this->getJson(itemUrl($this->video, '/submission'))->assertNotFound();
});

test('a locked module refuses a submission', function (): void {
    $lockedAssignment = ModuleItem::factory()->assignment()->create(['level_module_id' => $this->week3->id]);
    Sanctum::actingAs($this->student);

    $this->putJson(itemUrl($lockedAssignment, '/submission'), ['notes' => 'early'])->assertStatus(409)->assertJsonPath('code', 'ITEM_LOCKED');
});

test('score and feedback are visible to the student only once graded', function (): void {
    Sanctum::actingAs($this->student);
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'mine'])->assertCreated();

    // Staff have typed a score and feedback into the row, but not graded it: still hidden.
    AssignmentSubmission::query()->update(['score' => 47, 'feedback' => 'Draft comment', 'graded_by' => userWithRole('admissions-officer')->id]);

    foreach (['/submission', ''] as $suffix) {
        $json = $this->getJson(itemUrl($this->assignment, $suffix))->assertOk();
        $submission = $suffix === '' ? $json->json('data.assignment.submission') : $json->json('data');

        expect($submission['status'])->toBe('submitted')
            ->and($submission['score'])->toBeNull()
            ->and($submission['feedback'])->toBeNull()
            ->and($submission['graded_at'])->toBeNull()
            ->and($json->getContent())->not->toContain('Draft comment');
    }

    $staff = userWithRole('admissions-officer');
    app(GradeSubmission::class)->handle($staff, AssignmentSubmission::query()->firstOrFail(), 45, 'Well done');

    $graded = $this->getJson(itemUrl($this->assignment, '/submission'))->assertOk()
        ->assertJsonPath('data.status', 'graded')
        ->assertJsonPath('data.score', 45)
        ->assertJsonPath('data.max_score', 50)
        ->assertJsonPath('data.feedback', 'Well done')
        ->assertJsonPath('data.can_edit', false);

    // Who graded it is never shown to the learner.
    expect($graded->getContent())->not->toContain('graded_by')->and($graded->getContent())->not->toContain($staff->email);
    expect(AssignmentSubmission::query()->firstOrFail()->status)->toBe(SubmissionStatus::Graded);
});

test('grading notifies the student in app, unless they switched it off', function (): void {
    Sanctum::actingAs($this->student);
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'mine'])->assertCreated();
    $staff = userWithRole('admissions-officer');

    app(GradeSubmission::class)->handle($staff, AssignmentSubmission::query()->firstOrFail(), 30, null);
    Notification::assertSentTo($this->student, AssignmentGradedNotification::class, fn ($n) => $n->itemId === $this->assignment->id);
    Notification::assertSentToTimes($this->student, AssignmentGradedNotification::class, 1);

    StudentProfile::query()->updateOrCreate(['user_id' => $this->student->id], ['notify_in_app' => false]);
    app(GradeSubmission::class)->handle($staff, AssignmentSubmission::query()->firstOrFail(), 35, 'Corrected');
    Notification::assertSentToTimes($this->student, AssignmentGradedNotification::class, 1);
});

/* ---- dashboard reuses the same completion ---- */

test('the dashboard shows the same completion, the next item, and due and overdue assignments', function (): void {
    $overdue = ModuleItem::factory()->assignment()->create(['level_module_id' => $this->week1->id, 'sort_order' => 6, 'title' => 'Old task', 'due_at' => now()->subDays(2)]);
    Sanctum::actingAs($this->student);

    $dashboard = $this->getJson('/api/v1/student/dashboard')->assertOk();
    $outline = $this->getJson('/api/v1/student/learn/modules')->assertOk();

    expect($dashboard->json('data.completion_percent'))->toBe($outline->json('data.completion.percent'))
        ->and($dashboard->json('data.progress'))->toBe(['completed' => 0, 'total' => 6])
        ->and($dashboard->json('data.next_content_item.title'))->toBe('Intro video')
        ->and($dashboard->json('data.assignments.due.0.title'))->toBe('Build a page')
        ->and($dashboard->json('data.assignments.overdue.0.title'))->toBe('Old task')
        ->and($dashboard->json('data.quizzes.available.0.title'))->toBe('Quiz 1')
        ->and($dashboard->json('data.quizzes.in_progress'))->toBe([]);

    $this->postJson(itemUrl($this->video, '/complete'))->assertCreated();
    $this->postJson(itemUrl($this->doc, '/complete'))->assertCreated();
    $this->putJson(itemUrl($this->assignment, '/submission'), ['notes' => 'done'])->assertCreated();

    $dashboard = $this->getJson('/api/v1/student/dashboard')->assertOk();
    $outline = $this->getJson('/api/v1/student/learn/modules')->assertOk();

    // Video, document and one assignment of six items: 50%. The quiz (item four) is the next one in course order.
    expect($dashboard->json('data.completion_percent'))->toBe(50)->and($outline->json('data.completion.percent'))->toBe(50)
        ->and($dashboard->json('data.next_content_item.title'))->toBe('Quiz 1')
        ->and(collect($dashboard->json('data.assignments.due'))->pluck('title')->all())->not->toContain('Build a page')
        ->and($dashboard->json('data.assignments.overdue.0.title'))->toBe('Old task');
    expect($overdue->id)->not->toBeNull();
});

test('with no learning content the dashboard falls back to the figure staff recorded', function (): void {
    ModuleItem::query()->delete();
    EnrolmentAssessment::query()->create(['enrolment_id' => $this->enrolment->id, 'completion_percent' => 42]);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/dashboard')->assertOk()
        ->assertJsonPath('data.completion_percent', 42)
        ->assertJsonPath('data.next_content_item', null)
        ->assertJsonPath('data.assignments', ['due' => [], 'overdue' => []]);
});

/* ---- access ---- */

test('guests get 401, other roles get 403, and a pending password change blocks every route', function (): void {
    $urls = [
        ['GET', '/api/v1/student/learn/modules'],
        ['GET', itemUrl($this->video)],
        ['POST', itemUrl($this->video, '/complete')],
        ['GET', itemUrl($this->assignment, '/submission')],
        ['PUT', itemUrl($this->assignment, '/submission')],
    ];

    foreach ($urls as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    foreach (['instructor', 'admissions-officer', 'super-admin'] as $role) {
        $user = userWithRole($role);
        Sanctum::actingAs($user);

        foreach ($urls as [$method, $url]) {
            if ($role === 'super-admin') {
                // Passes the gate, but ownership still limits what it can reach: it has no enrolment.
                $this->json($method, $url, ['notes' => 'x'])->assertStatus($url === '/api/v1/student/learn/modules' ? 409 : 404);

                continue;
            }

            $this->json($method, $url)->assertForbidden();
        }
    }

    $this->student->forceFill(['must_change_password' => true])->save();
    Sanctum::actingAs($this->student);

    foreach ($urls as [$method, $url]) {
        $this->json($method, $url)->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }
});

test('lists are validated: cohort_id must be a uuid and item ids must be uuids', function (): void {
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/learn/modules?cohort_id=nope')->assertUnprocessable();
    $this->getJson('/api/v1/student/learn/items/not-a-uuid')->assertNotFound();
});

/* ---- concurrency note ---- */

test('two quick completes leave one row (the unique key holds; row locks are no-ops on SQLite)', function (): void {
    Sanctum::actingAs($this->student);

    $this->postJson(itemUrl($this->video, '/complete'))->assertCreated();
    // Simulate the loser of a race: the row exists by the time its insert runs.
    $this->postJson(itemUrl($this->video, '/complete'))->assertOk();

    expect(DB::table('item_completions')->where('module_item_id', $this->video->id)->count())->toBe(1);
});

/* ---- queries ---- */

/** Counts the queries one request makes. */
function learnQueries(string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->getJson($url)->assertSuccessful();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

test('the outline and the dashboard make the same number of queries however much content there is', function (): void {
    Sanctum::actingAs($this->student);

    foreach (['/api/v1/student/learn/modules', '/api/v1/student/dashboard'] as $url) {
        learnQueries($url);
        $small = learnQueries($url);

        foreach (range(1, 4) as $n) {
            $module = learnModule($this->level, ['is_published' => true, 'sort_order' => 10 + $n]);
            ModuleItem::factory()->count(3)->create(['level_module_id' => $module->id]);
            ModuleItem::factory()->assignment()->create(['level_module_id' => $module->id]);
            ItemCompletion::query()->create(['enrolment_id' => $this->enrolment->id, 'module_item_id' => ModuleItem::query()->where('level_module_id', $module->id)->firstOrFail()->id, 'completed_at' => now()]);
        }

        expect(learnQueries($url))->toBe($small)->and($small)->toBeLessThanOrEqual(24);
    }
});
