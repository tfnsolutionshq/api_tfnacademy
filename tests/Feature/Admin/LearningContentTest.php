<?php

declare(strict_types=1);

use App\Enums\AuditKind;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\AssignmentSubmission;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\ItemCompletion;
use App\Models\LevelModule;
use App\Models\MediaAsset;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\User;
use App\Notifications\AssignmentGradedNotification;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Notification::fake();
    seedRolesAndPermissions();
    $this->withoutMiddleware(ThrottleRequests::class);

    $this->programme = Programme::factory()->create();
    $this->level = ProgrammeLevel::factory()->create(['programme_id' => $this->programme->id]);
    $this->module = LevelModule::factory()->create(['programme_level_id' => $this->level->id, 'name' => 'Week 1', 'sort_order' => 1]);
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id]);
});

function modulePath(?LevelModule $module = null, string $suffix = ''): string
{
    $module ??= test()->module;

    return "/api/v1/admin/programmes/{$module->level->programme_id}/levels/{$module->programme_level_id}/modules/{$module->id}{$suffix}";
}

function mediaAsset(string $mime): MediaAsset
{
    return MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/'.fake()->uuid().'.bin', 'mime_type' => $mime, 'size_bytes' => 100]);
}

function makeSubmission(array $item = [], ?User $student = null, array $submission = []): AssignmentSubmission
{
    $student ??= userWithRole('student', ['email' => fake()->unique()->safeEmail(), 'name' => fake()->name()]);
    $assignment = ModuleItem::factory()->assignment(50)->create(['level_module_id' => test()->module->id, 'is_published' => true, ...$item]);
    $application = Application::factory()->create(['programme_id' => test()->programme->id, 'email' => $student->email]);
    $enrolment = Enrolment::factory()->create([
        'application_id' => $application->id, 'programme_id' => test()->programme->id, 'cohort_id' => test()->cohort->id,
        'user_id' => $student->id, 'status' => EnrolmentStatus::Active,
    ]);

    return AssignmentSubmission::query()->create([
        'enrolment_id' => $enrolment->id, 'module_item_id' => $assignment->id, 'notes' => 'my work', 'link' => 'https://example.com/w',
        'submitted_at' => now(), ...$submission,
    ]);
}

/* ---- modules ---- */

test('staff publish a module and set the week it opens, audited', function (): void {
    actingAsRole('content-manager');

    expect($this->module->refresh()->is_published)->toBeFalse();

    $this->patchJson(modulePath(), ['is_published' => true, 'unlock_week' => 3])->assertOk()
        ->assertJsonPath('data.is_published', true)
        ->assertJsonPath('data.unlock_week', 3);

    expect(LevelModule::query()->findOrFail($this->module->id)->unlock_week)->toBe(3)
        ->and(AuditLog::query()->where('action', 'programme.module_updated')->count())->toBe(1);

    // No change, no second record.
    $this->patchJson(modulePath(), ['is_published' => true])->assertOk();
    expect(AuditLog::query()->where('action', 'programme.module_updated')->count())->toBe(1);

    $this->patchJson(modulePath(), ['unlock_week' => null])->assertOk()->assertJsonPath('data.unlock_week', null);
    $this->patchJson(modulePath(), ['unlock_week' => 0])->assertUnprocessable();
    $this->patchJson(modulePath(), ['is_published' => 'maybe'])->assertUnprocessable();
});

test('a module of another programme or level is not reachable through this one', function (): void {
    actingAsRole('content-manager');
    $other = LevelModule::factory()->create();

    $this->patchJson("/api/v1/admin/programmes/{$this->programme->id}/levels/{$this->level->id}/modules/{$other->id}", ['is_published' => true])->assertNotFound();
    expect($other->refresh()->is_published)->toBeFalse();
});

/* ---- items ---- */

test('items are created as drafts and each type needs what it needs', function (): void {
    actingAsRole('content-manager');

    $video = $this->postJson(modulePath(null, '/items'), ['type' => 'video', 'title' => 'Intro', 'external_url' => 'https://videos.example.com/1', 'duration_minutes' => 12])
        ->assertCreated()
        ->assertJsonPath('data.type', 'video')
        ->assertJsonPath('data.is_published', false)
        ->assertJsonPath('data.sort_order', 1);

    $doc = $this->postJson(modulePath(null, '/items'), ['type' => 'document', 'title' => 'Notes', 'media_asset_id' => mediaAsset('application/pdf')->id])
        ->assertCreated()->assertJsonPath('data.sort_order', 2);

    $this->postJson(modulePath(null, '/items'), ['type' => 'assignment', 'title' => 'Build', 'instructions' => 'Do it', 'max_score' => 100, 'due_at' => now()->addWeek()->toIso8601String()])
        ->assertCreated()->assertJsonPath('data.max_score', 100);

    $session = ClassSession::factory()->create(['cohort_id' => $this->cohort->id]);
    $this->postJson(modulePath(null, '/items'), ['type' => 'live_class', 'title' => 'Live', 'class_session_id' => $session->id])->assertCreated();
    $this->postJson(modulePath(null, '/items'), ['type' => 'quiz', 'title' => 'Quiz'])->assertCreated();

    expect(ModuleItem::query()->count())->toBe(5)
        ->and(AuditLog::query()->where('action', 'programme.item_created')->count())->toBe(5)
        ->and($video->json('data.id'))->not->toBe($doc->json('data.id'));
});

test('item validation: https only, the right kind of file, required fields, a session of this programme', function (): void {
    actingAsRole('content-manager');
    $post = fn (array $body) => $this->postJson(modulePath(null, '/items'), $body);

    $post(['title' => 'No type'])->assertUnprocessable()->assertJsonValidationErrors(['type']);
    $post(['type' => 'video', 'title' => 'Nothing to play'])->assertUnprocessable()->assertJsonValidationErrors(['media_asset_id']);
    $post(['type' => 'video', 'title' => 'x', 'external_url' => 'http://videos.example.com/1'])->assertUnprocessable()->assertJsonValidationErrors(['external_url']);
    $post(['type' => 'video', 'title' => 'x', 'external_url' => 'javascript:alert(1)'])->assertUnprocessable()->assertJsonValidationErrors(['external_url']);
    $post(['type' => 'video', 'title' => 'x', 'media_asset_id' => mediaAsset('application/pdf')->id])->assertUnprocessable()->assertJsonValidationErrors(['media_asset_id']);
    $post(['type' => 'document', 'title' => 'x', 'media_asset_id' => mediaAsset('video/mp4')->id])->assertUnprocessable()->assertJsonValidationErrors(['media_asset_id']);
    $post(['type' => 'document', 'title' => 'x', 'media_asset_id' => fake()->uuid()])->assertUnprocessable();
    $post(['type' => 'assignment', 'title' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['instructions', 'max_score']);
    $post(['type' => 'assignment', 'title' => 'x', 'instructions' => 'y', 'max_score' => 0])->assertUnprocessable();
    $post(['type' => 'live_class', 'title' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['class_session_id']);

    $foreign = ClassSession::factory()->create(); // a cohort of some other programme
    $post(['type' => 'live_class', 'title' => 'x', 'class_session_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors(['class_session_id']);
    $post(['type' => 'bogus', 'title' => 'x'])->assertUnprocessable();

    expect(ModuleItem::query()->count())->toBe(0);
});

test('fields that do not belong to the type are dropped, and a file wins over a link sent with it', function (): void {
    actingAsRole('content-manager');
    $pdf = mediaAsset('application/pdf');

    $this->postJson(modulePath(null, '/items'), [
        'type' => 'document', 'title' => 'Both', 'media_asset_id' => $pdf->id, 'external_url' => 'https://example.com/x', 'instructions' => 'ignored', 'max_score' => 10,
    ])->assertCreated()
        ->assertJsonPath('data.media_asset_id', $pdf->id)
        ->assertJsonPath('data.external_url', null)
        ->assertJsonPath('data.instructions', null)
        ->assertJsonPath('data.max_score', null);
});

test('an item can be updated but its type cannot change, and a partial update cannot break it', function (): void {
    actingAsRole('content-manager');
    $item = ModuleItem::factory()->assignment()->create(['level_module_id' => $this->module->id]);
    $path = modulePath(null, "/items/{$item->id}");

    $this->patchJson($path, ['title' => 'Renamed', 'max_score' => 80])->assertOk()->assertJsonPath('data.title', 'Renamed')->assertJsonPath('data.max_score', 80);
    $this->patchJson($path, ['type' => 'video'])->assertUnprocessable()->assertJsonValidationErrors(['type']);
    $this->patchJson($path, ['instructions' => null])->assertUnprocessable()->assertJsonValidationErrors(['instructions']);

    expect(AuditLog::query()->where('action', 'programme.item_updated')->count())->toBe(1)
        ->and($item->refresh()->title)->toBe('Renamed');

    // Same data again changes nothing and records nothing.
    $this->patchJson($path, ['title' => 'Renamed'])->assertOk();
    expect(AuditLog::query()->where('action', 'programme.item_updated')->count())->toBe(1);
});

test('publishing and unpublishing an item is idempotent and audited', function (): void {
    actingAsRole('content-manager');
    $item = ModuleItem::factory()->draft()->create(['level_module_id' => $this->module->id]);

    $this->postJson(modulePath(null, "/items/{$item->id}/publish"))->assertOk()->assertJsonPath('data.is_published', true);
    $this->postJson(modulePath(null, "/items/{$item->id}/publish"))->assertOk();
    expect(AuditLog::query()->where('action', 'programme.item_published')->count())->toBe(1);

    $this->postJson(modulePath(null, "/items/{$item->id}/unpublish"))->assertOk()->assertJsonPath('data.is_published', false);
    expect(AuditLog::query()->where('action', 'programme.item_unpublished')->count())->toBe(1);
});

test('items can be reordered, but every item must be listed once', function (): void {
    actingAsRole('content-manager');
    [$a, $b, $c] = ModuleItem::factory()->count(3)->sequence(['sort_order' => 1], ['sort_order' => 2], ['sort_order' => 3])->create(['level_module_id' => $this->module->id])->all();

    $this->putJson(modulePath(null, '/items/order'), ['item_ids' => [$c->id, $a->id]])->assertUnprocessable()->assertJsonValidationErrors(['item_ids']);
    $this->putJson(modulePath(null, '/items/order'), ['item_ids' => [$c->id, $a->id, $b->id]])->assertOk()
        ->assertJsonPath('data.0.id', $c->id)->assertJsonPath('data.2.id', $b->id);

    expect($c->refresh()->sort_order)->toBe(1)->and($b->refresh()->sort_order)->toBe(3)
        ->and(AuditLog::query()->where('action', 'programme.items_reordered')->count())->toBe(1);
});

test('an item nobody has worked on can be deleted; one with progress or submissions cannot', function (): void {
    actingAsRole('content-manager');
    $unused = ModuleItem::factory()->create(['level_module_id' => $this->module->id]);
    $this->deleteJson(modulePath(null, "/items/{$unused->id}"))->assertNoContent();
    expect(ModuleItem::query()->find($unused->id))->toBeNull()
        ->and(AuditLog::query()->where('action', 'programme.item_deleted')->count())->toBe(1);

    $submission = makeSubmission();
    $this->deleteJson(modulePath(null, "/items/{$submission->module_item_id}"))->assertStatus(409);

    $video = ModuleItem::factory()->create(['level_module_id' => $this->module->id]);
    ItemCompletion::query()->create(['enrolment_id' => $submission->enrolment_id, 'module_item_id' => $video->id, 'completed_at' => now()]);
    $this->deleteJson(modulePath(null, "/items/{$video->id}"))->assertStatus(409);

    expect(ModuleItem::query()->whereKey([$submission->module_item_id, $video->id])->count())->toBe(2);
});

test('the item list searches, filters, sorts and paginates, and refuses unlisted fields', function (): void {
    actingAsRole('content-manager');
    ModuleItem::factory()->create(['level_module_id' => $this->module->id, 'title' => 'Alpha video', 'sort_order' => 2, 'is_published' => true]);
    ModuleItem::factory()->assignment()->create(['level_module_id' => $this->module->id, 'title' => 'Beta task', 'sort_order' => 1, 'is_published' => false]);
    ModuleItem::factory()->quiz()->create(['level_module_id' => $this->module->id, 'title' => 'Gamma quiz', 'sort_order' => 3]);
    ModuleItem::factory()->create(['title' => 'Other module item']);
    $list = modulePath(null, '/items');

    // Default order is the course order, drafts included, and only this module's items.
    expect($this->getJson($list)->assertOk()->json('data.*.title'))->toBe(['Beta task', 'Alpha video', 'Gamma quiz']);
    expect($this->getJson("{$list}?q=alpha")->json('data.*.title'))->toBe(['Alpha video']);
    expect($this->getJson("{$list}?filter[type]=assignment")->json('data.*.title'))->toBe(['Beta task']);
    expect($this->getJson("{$list}?filter[is_published]=0")->json('data.*.title'))->toContain('Beta task')->not->toContain('Alpha video');
    expect($this->getJson("{$list}?sort=-title")->json('data.0.title'))->toBe('Gamma quiz');
    expect($this->getJson("{$list}?per_page=2")->json('meta.per_page'))->toBe(2);
    $this->getJson("{$list}?per_page=101")->assertUnprocessable();
    $this->getJson("{$list}?sort=due_at")->assertUnprocessable();
    $this->getJson("{$list}?filter[media_asset_id]=x")->assertUnprocessable();
});

test('the curriculum sync cannot remove a module that holds learning content', function (): void {
    actingAsRole('content-manager');
    $empty = LevelModule::factory()->create(['programme_level_id' => $this->level->id, 'sort_order' => 2]);
    ModuleItem::factory()->create(['level_module_id' => $this->module->id]);
    $base = ['kind' => $this->level->kind->value, 'prerequisites' => 'x', 'expectations' => 'y'];
    $put = fn (array $modules) => $this->putJson("/api/v1/admin/programmes/{$this->programme->id}/curriculum", ['levels' => [[...$base, 'modules' => $modules]]]);

    // Leaving out the module that has content is refused and nothing changes.
    $put([['id' => $empty->id, 'name' => 'Only this']])->assertStatus(409);
    expect(LevelModule::query()->count())->toBe(2)->and(ModuleItem::query()->count())->toBe(1);

    // Dropping a module without content still works, and keeping the one with content leaves it published as it was.
    $this->module->update(['is_published' => true, 'unlock_week' => 2]);
    $put([['id' => $this->module->id, 'name' => 'Renamed week one']])->assertOk();

    expect(LevelModule::query()->find($empty->id))->toBeNull()
        ->and($this->module->refresh()->name)->toBe('Renamed week one')
        ->and($this->module->is_published)->toBeTrue()
        ->and($this->module->unlock_week)->toBe(2);
});

/* ---- who may do what ---- */

test('content managers author but cannot grade; admissions staff grade but cannot author', function (): void {
    $submission = makeSubmission();
    $item = ModuleItem::factory()->create(['level_module_id' => $this->module->id]);

    actingAsRole('content-manager');
    $this->patchJson(modulePath(), ['is_published' => true])->assertOk();
    $this->getJson('/api/v1/admin/assignments/submissions')->assertForbidden();
    $this->postJson("/api/v1/admin/assignments/submissions/{$submission->id}/grade", ['score' => 10])->assertForbidden();

    foreach (['admissions-officer', 'support'] as $role) {
        actingAsRole($role);
        $this->getJson('/api/v1/admin/assignments/submissions')->assertOk();
        $this->patchJson(modulePath(), ['is_published' => false])->assertForbidden();
        $this->postJson(modulePath(null, '/items'), ['type' => 'quiz', 'title' => 'x'])->assertForbidden();
        $this->deleteJson(modulePath(null, "/items/{$item->id}"))->assertForbidden();
    }

    foreach (['finance-officer', 'hub-manager', 'instructor', 'student'] as $role) {
        actingAsRole($role);
        $this->getJson('/api/v1/admin/assignments/submissions')->assertForbidden();
        $this->postJson("/api/v1/admin/assignments/submissions/{$submission->id}/grade", ['score' => 10])->assertForbidden();
    }

    expect($submission->refresh()->score)->toBeNull();
});

/* ---- submissions ---- */

test('staff see every submission with who sent it, and can search, filter and sort', function (): void {
    actingAsRole('admissions-officer');
    $ada = userWithRole('student', ['name' => 'Ada Obi', 'email' => 'ada@gmail.com']);
    $bola = userWithRole('student', ['name' => 'Bola Ade', 'email' => 'bola@gmail.com']);
    $first = makeSubmission(['title' => 'Landing page'], $ada, ['submitted_at' => now()->subDays(2), 'score' => 40, 'status' => 'graded']);
    $second = makeSubmission(['title' => 'Portfolio'], $bola, ['submitted_at' => now()->subDay(), 'is_late' => true]);
    $list = '/api/v1/admin/assignments/submissions';

    $all = $this->getJson($list)->assertOk()->assertJsonPath('data.0.id', $second->id);
    expect($all->json('data.0.student'))->toBe(['id' => $bola->id, 'name' => 'Bola Ade', 'email' => 'bola@gmail.com'])
        ->and($all->json('data.0.link'))->toBe('https://example.com/w')
        ->and($all->json('data.0.max_score'))->toBe(50);

    expect($this->getJson("{$list}?q=ada")->json('data.*.id'))->toBe([$first->id])
        ->and($this->getJson("{$list}?q=portfolio")->json('data.*.id'))->toBe([$second->id])
        ->and($this->getJson("{$list}?q=bola@gmail")->json('data.*.id'))->toBe([$second->id])
        ->and($this->getJson("{$list}?filter[status]=graded")->json('data.*.id'))->toBe([$first->id])
        ->and($this->getJson("{$list}?filter[is_late]=1")->json('data.*.id'))->toBe([$second->id])
        ->and($this->getJson("{$list}?filter[item_id]={$first->module_item_id}")->json('data.*.id'))->toBe([$first->id])
        ->and($this->getJson("{$list}?filter[cohort_id]={$this->cohort->id}")->json('data'))->toHaveCount(2)
        ->and($this->getJson("{$list}?filter[cohort_id]=".fake()->uuid())->json('data'))->toBe([])
        ->and($this->getJson("{$list}?filter[submitted_from]=".now()->subDay()->subHour()->toDateString())->json('data'))->toHaveCount(1)
        ->and($this->getJson("{$list}?sort=submitted_at")->json('data.0.id'))->toBe($first->id)
        ->and($this->getJson("{$list}?sort=-score")->json('data.0.id'))->toBe($first->id);

    $this->getJson("{$list}?sort=notes")->assertUnprocessable();
    $this->getJson("{$list}?filter[notes]=x")->assertUnprocessable();
    $this->getJson("{$list}?filter[cohort_id]=not-a-uuid")->assertUnprocessable();
    $this->getJson("{$list}?per_page=101")->assertUnprocessable();
    $this->getJson("{$list}/{$first->id}")->assertOk()->assertJsonPath('data.student.name', 'Ada Obi');
    $this->getJson("{$list}/".fake()->uuid())->assertNotFound();
});

test('grading sets score and feedback, notifies the learner and is audited; the score is bounded', function (): void {
    $staff = actingAsRole('admissions-officer');
    $student = userWithRole('student', ['email' => 'ada@gmail.com']);
    $submission = makeSubmission([], $student);
    $path = "/api/v1/admin/assignments/submissions/{$submission->id}/grade";

    $this->postJson($path, [])->assertUnprocessable()->assertJsonValidationErrors(['score']);
    $this->postJson($path, ['score' => -1])->assertUnprocessable();
    $this->postJson($path, ['score' => 51])->assertUnprocessable()->assertJsonValidationErrors(['score']); // item max is 50
    $this->postJson($path, ['score' => 'ten'])->assertUnprocessable();
    expect($submission->refresh()->status->value)->toBe('submitted');

    $this->postJson($path, ['score' => 42, 'feedback' => 'Good structure'])->assertOk()
        ->assertJsonPath('data.status', 'graded')
        ->assertJsonPath('data.score', 42)
        ->assertJsonPath('data.feedback', 'Good structure');

    $audit = AuditLog::query()->where('action', 'assignment.graded')->firstOrFail();
    expect($submission->refresh()->graded_by)->toBe($staff->id)
        ->and($audit->actor_id)->toBe($staff->id)
        ->and($audit->metadata['score'])->toBe(42)
        ->and(json_encode($audit->metadata))->not->toContain('Good structure');
    Notification::assertSentTo($student, AssignmentGradedNotification::class);

    // A correction is allowed and recorded as a re-grade.
    $this->postJson($path, ['score' => 45])->assertOk()->assertJsonPath('data.score', 45)->assertJsonPath('data.feedback', null);
    expect(AuditLog::query()->where('action', 'assignment.graded')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'assignment.graded')->latest('created_at')->get()->contains(fn ($log) => $log->metadata['regrade'] === true))->toBeTrue();
});

test('the activity feed shows learning actions with their kind', function (): void {
    $actor = actingAsRole('super-admin');
    $this->patchJson(modulePath(), ['is_published' => true])->assertOk();

    expect(AuditLog::query()->where('action', 'programme.module_updated')->value('kind'))->toBe('cohort')
        ->and(AuditKind::fromAction('assignment.graded'))->toBe(AuditKind::Classroom)
        ->and(AuditKind::fromAction('learn.item_completed'))->toBe(AuditKind::Classroom)
        ->and($actor)->toBeInstanceOf(User::class);
    expect(Sanctum::actingAs($actor))->toBe($actor);
});
