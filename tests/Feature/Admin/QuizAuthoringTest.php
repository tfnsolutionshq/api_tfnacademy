<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    seedRolesAndPermissions();
    $this->withoutMiddleware(ThrottleRequests::class);

    $this->programme = Programme::factory()->create();
    $this->level = ProgrammeLevel::factory()->create(['programme_id' => $this->programme->id]);
    $this->module = LevelModule::factory()->create(['programme_level_id' => $this->level->id, 'name' => 'Week 1', 'sort_order' => 1]);
    $this->quiz = ModuleItem::factory()->quiz()->draft()->create(['level_module_id' => $this->module->id, 'title' => 'Basics quiz', 'time_limit_minutes' => null, 'pass_percent' => null, 'max_attempts' => null]);
});

function quizAdminPath(?ModuleItem $item = null, string $suffix = ''): string
{
    $item ??= test()->quiz;
    $module = $item->module;

    return "/api/v1/admin/programmes/{$module->level->programme_id}/levels/{$module->programme_level_id}/modules/{$module->id}/items/{$item->id}/quiz{$suffix}";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quizQuestionPayload(array $overrides = []): array
{
    return [
        'prompt' => 'What does HTML stand for?',
        'options' => ['HyperText Markup Language', 'High Tech Modern Language', 'Home Tool Markup Language'],
        'correct_index' => 0,
        'explanation' => 'It is the markup language of the web.',
        ...$overrides,
    ];
}

function quizReady(): ModuleItem
{
    $quiz = test()->quiz;
    $quiz->update(['time_limit_minutes' => 20, 'pass_percent' => 60, 'max_attempts' => 2]);
    QuizQuestion::factory()->create(['module_item_id' => $quiz->id]);

    return $quiz->refresh();
}

/* ---- reading ---- */

test('staff see the rules, every question with its correct answer, and what is missing before publishing', function (): void {
    actingAsRole('content-manager');
    QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id, 'prompt' => 'First?', 'options' => ['a', 'b', 'c'], 'correct_index' => 2, 'sort_order' => 1]);

    $this->getJson(quizAdminPath())->assertOk()
        ->assertJsonPath('data.item_id', $this->quiz->id)
        ->assertJsonPath('data.is_published', false)
        ->assertJsonPath('data.questions.0.prompt', 'First?')
        ->assertJsonPath('data.questions.0.correct_index', 2)
        ->assertJsonPath('data.questions.0.explanation', 'Because of the first rule.')
        ->assertJsonPath('data.ready_to_publish', false)
        ->assertJsonPath('data.problems', ['Set a time limit before publishing the quiz.', 'Set a pass mark before publishing the quiz.']);
});

test('a quiz screen only exists for quiz items', function (): void {
    actingAsRole('content-manager');
    $video = ModuleItem::factory()->create(['level_module_id' => $this->module->id]);

    $this->getJson(quizAdminPath($video))->assertNotFound();
    $this->putJson(quizAdminPath($video), ['pass_percent' => 50])->assertNotFound();
    $this->postJson(quizAdminPath($video, '/questions'), quizQuestionPayload())->assertNotFound();
});

test('the item list and item resource show the quiz settings', function (): void {
    actingAsRole('content-manager');
    quizReady();

    $this->getJson("/api/v1/admin/programmes/{$this->programme->id}/levels/{$this->level->id}/modules/{$this->module->id}/items")->assertOk()
        ->assertJsonPath('data.0.time_limit_minutes', 20)
        ->assertJsonPath('data.0.pass_percent', 60)
        ->assertJsonPath('data.0.max_attempts', 2)
        ->assertJsonPath('data.0.allow_review', false);
});

/* ---- settings ---- */

test('staff set the time limit, pass mark, attempt limit and review, audited; omitted fields are kept', function (): void {
    $actor = actingAsRole('content-manager');

    $this->putJson(quizAdminPath(), ['time_limit_minutes' => 25, 'pass_percent' => 80, 'max_attempts' => 3, 'allow_review' => true])->assertOk()
        ->assertJsonPath('data.time_limit_minutes', 25)
        ->assertJsonPath('data.pass_percent', 80)
        ->assertJsonPath('data.max_attempts', 3)
        ->assertJsonPath('data.allow_review', true);

    $this->putJson(quizAdminPath(), ['pass_percent' => 70])->assertOk()
        ->assertJsonPath('data.time_limit_minutes', 25)
        ->assertJsonPath('data.pass_percent', 70);

    // Empty attempt limit means unlimited.
    $this->putJson(quizAdminPath(), ['max_attempts' => null])->assertOk()->assertJsonPath('data.max_attempts', null);

    $log = AuditLog::query()->where('action', 'programme.quiz_settings_updated')->first();
    expect(AuditLog::query()->where('action', 'programme.quiz_settings_updated')->count())->toBe(3)
        ->and($log->actor_id)->toBe($actor->id);

    // Saving the same values changes and audits nothing.
    $this->putJson(quizAdminPath(), ['pass_percent' => 70])->assertOk();
    expect(AuditLog::query()->where('action', 'programme.quiz_settings_updated')->count())->toBe(3);
});

test('settings are validated', function (): void {
    actingAsRole('content-manager');

    foreach ([
        ['time_limit_minutes' => 0], ['time_limit_minutes' => 241], ['time_limit_minutes' => '30'], ['time_limit_minutes' => 1.5], ['time_limit_minutes' => null],
        ['pass_percent' => 0], ['pass_percent' => 101], ['pass_percent' => 'high'], ['pass_percent' => null],
        ['max_attempts' => 0], ['max_attempts' => 21], ['max_attempts' => 'two'],
        ['allow_review' => 'maybe'], ['allow_review' => null],
    ] as $bad) {
        $this->putJson(quizAdminPath(), $bad)->assertUnprocessable();
    }

    expect($this->quiz->refresh()->time_limit_minutes)->toBeNull();
});

/* ---- questions ---- */

test('a question is added with its options and correct answer, in order, audited', function (): void {
    $actor = actingAsRole('content-manager');

    $this->postJson(quizAdminPath(null, '/questions'), quizQuestionPayload())->assertCreated()
        ->assertJsonPath('data.questions.0.prompt', 'What does HTML stand for?')
        ->assertJsonPath('data.questions.0.correct_index', 0)
        ->assertJsonPath('data.questions.0.sort_order', 1);
    $this->postJson(quizAdminPath(null, '/questions'), quizQuestionPayload(['prompt' => 'Second?', 'options' => [' Yes ', 'No'], 'correct_index' => 1, 'explanation' => '  ']))->assertCreated()
        ->assertJsonPath('data.questions.1.sort_order', 2)
        ->assertJsonPath('data.questions.1.options', ['Yes', 'No'])
        ->assertJsonPath('data.questions.1.explanation', null);

    expect(QuizQuestion::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'programme.quiz_question_created')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'programme.quiz_question_created')->first()->actor_id)->toBe($actor->id);
});

test('question input is validated: option count, duplicates, blanks, the correct index and whole numbers only', function (): void {
    actingAsRole('content-manager');
    $url = quizAdminPath(null, '/questions');

    foreach ([
        ['prompt' => ''], ['prompt' => str_repeat('x', 1001)], ['prompt' => null],
        ['options' => ['only one']], ['options' => ['a', 'b', 'c', 'd', 'e', 'f', 'g']], ['options' => []], ['options' => 'a,b'],
        ['options' => ['Same', ' same ']], ['options' => ['a', '   ']], ['options' => ['a', str_repeat('x', 301)]], ['options' => ['a', ['nested']]],
        ['correct_index' => -1], ['correct_index' => 3], ['correct_index' => 6], ['correct_index' => '1'], ['correct_index' => 1.5], ['correct_index' => null],
        ['explanation' => str_repeat('x', 2001)],
    ] as $bad) {
        $this->postJson($url, quizQuestionPayload($bad))->assertUnprocessable();
    }

    $without = quizQuestionPayload();
    unset($without['correct_index']);
    $this->postJson($url, $without)->assertUnprocessable();

    expect(QuizQuestion::query()->count())->toBe(0);
});

test('a quiz holds at most 50 questions', function (): void {
    actingAsRole('content-manager');
    QuizQuestion::factory()->count(50)->create(['module_item_id' => $this->quiz->id]);

    $this->postJson(quizAdminPath(null, '/questions'), quizQuestionPayload())->assertUnprocessable();
    expect(QuizQuestion::query()->count())->toBe(50);
});

test('a question is replaced, and a question of another quiz cannot be reached through this one', function (): void {
    actingAsRole('content-manager');
    $question = QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id]);
    $other = QuizQuestion::factory()->create(['module_item_id' => ModuleItem::factory()->quiz()->create(['level_module_id' => $this->module->id])->id]);

    $this->putJson(quizAdminPath(null, "/questions/{$question->id}"), quizQuestionPayload(['prompt' => 'Reworded?', 'correct_index' => 2]))->assertOk()
        ->assertJsonPath('data.questions.0.prompt', 'Reworded?')
        ->assertJsonPath('data.questions.0.correct_index', 2);
    expect(AuditLog::query()->where('action', 'programme.quiz_question_updated')->count())->toBe(1);

    $this->putJson(quizAdminPath(null, "/questions/{$other->id}"), quizQuestionPayload())->assertNotFound();
    $this->deleteJson(quizAdminPath(null, "/questions/{$other->id}"))->assertNotFound();
    $this->putJson(quizAdminPath(null, '/questions/not-a-uuid'), quizQuestionPayload())->assertNotFound();
    expect($other->refresh()->prompt)->not->toBe('What does HTML stand for?');
});

test('questions are removed, but a published quiz keeps at least one', function (): void {
    actingAsRole('content-manager');
    $quiz = quizReady();
    $second = QuizQuestion::factory()->create(['module_item_id' => $quiz->id, 'sort_order' => 2]);
    $quiz->update(['is_published' => true]);

    $this->deleteJson(quizAdminPath($quiz, "/questions/{$second->id}"))->assertNoContent();
    $last = QuizQuestion::query()->firstOrFail();
    $this->deleteJson(quizAdminPath($quiz, "/questions/{$last->id}"))->assertStatus(409);
    expect(QuizQuestion::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'programme.quiz_question_deleted')->count())->toBe(1);

    // Unpublished, the last one may go.
    $quiz->update(['is_published' => false]);
    $this->deleteJson(quizAdminPath($quiz, "/questions/{$last->id}"))->assertNoContent();
});

test('questions are reordered, and the list must name every question once', function (): void {
    actingAsRole('content-manager');
    [$a, $b, $c] = collect([1, 2, 3])->map(fn (int $n) => QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id, 'sort_order' => $n, 'prompt' => "Q{$n}"]))->all();

    $this->putJson(quizAdminPath(null, '/questions/order'), ['question_ids' => [$c->id, $a->id, $b->id]])->assertOk()
        ->assertJsonPath('data.questions.0.prompt', 'Q3')
        ->assertJsonPath('data.questions.2.prompt', 'Q2');
    expect(AuditLog::query()->where('action', 'programme.quiz_questions_reordered')->count())->toBe(1);

    $this->putJson(quizAdminPath(null, '/questions/order'), ['question_ids' => [$a->id, $b->id]])->assertUnprocessable();
    $this->putJson(quizAdminPath(null, '/questions/order'), ['question_ids' => [$a->id, $a->id, $b->id]])->assertUnprocessable();
    $this->putJson(quizAdminPath(null, '/questions/order'), ['question_ids' => [$a->id, $b->id, fake()->uuid()]])->assertUnprocessable();
});

/* ---- publishing ---- */

test('a quiz cannot be published until it has settings and at least one question', function (): void {
    actingAsRole('content-manager');
    $publish = "/api/v1/admin/programmes/{$this->programme->id}/levels/{$this->level->id}/modules/{$this->module->id}/items/{$this->quiz->id}/publish";

    $this->postJson($publish)->assertUnprocessable()->assertJsonValidationErrors('is_published');
    expect($this->quiz->refresh()->is_published)->toBeFalse();

    $this->quiz->update(['time_limit_minutes' => 20, 'pass_percent' => 60]);
    $this->postJson($publish)->assertUnprocessable()
        ->assertJsonPath('errors.is_published.0', 'Add at least one question before publishing the quiz.');

    QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id]);
    $this->postJson($publish)->assertOk()->assertJsonPath('data.is_published', true);
    $this->getJson(quizAdminPath())->assertJsonPath('data.ready_to_publish', true)->assertJsonPath('data.problems', []);

    $this->postJson(str_replace('/publish', '/unpublish', $publish))->assertOk()->assertJsonPath('data.is_published', false);
});

test('a quiz cannot be created or saved as published while it is incomplete', function (): void {
    actingAsRole('content-manager');
    $items = "/api/v1/admin/programmes/{$this->programme->id}/levels/{$this->level->id}/modules/{$this->module->id}/items";

    $this->postJson($items, ['type' => 'quiz', 'title' => 'New quiz', 'is_published' => true])->assertUnprocessable()->assertJsonValidationErrors('is_published');
    $this->postJson($items, ['type' => 'quiz', 'title' => 'New quiz'])->assertCreated()->assertJsonPath('data.is_published', false);

    $this->patchJson("{$items}/{$this->quiz->id}", ['is_published' => true])->assertUnprocessable();
    expect($this->quiz->refresh()->is_published)->toBeFalse();
});

/* ---- deleting ---- */

test('a quiz that learners have attempted cannot be deleted; an untouched one is deleted with its questions', function (): void {
    actingAsRole('content-manager');
    $quiz = quizReady();
    $items = "/api/v1/admin/programmes/{$this->programme->id}/levels/{$this->level->id}/modules/{$this->module->id}/items";

    $cohort = Cohort::factory()->create(['programme_id' => $this->programme->id]);
    $student = userWithRole('student', ['email' => 'ada@gmail.com']);
    $application = Application::factory()->create(['programme_id' => $this->programme->id, 'email' => $student->email, 'status' => ApplicationStatus::Enrolled]);
    $enrolment = Enrolment::factory()->create([
        'application_id' => $application->id, 'programme_id' => $this->programme->id, 'cohort_id' => $cohort->id,
        'user_id' => $student->id, 'status' => EnrolmentStatus::Active,
    ]);
    QuizAttempt::query()->create([
        'enrolment_id' => $enrolment->id, 'module_item_id' => $quiz->id, 'number' => 1, 'started_at' => now(), 'expires_at' => now()->addMinutes(20),
        'snapshot' => ['questions' => []], 'question_count' => 0, 'pass_percent' => 60,
    ]);

    $this->deleteJson("{$items}/{$quiz->id}")->assertStatus(409);
    expect(ModuleItem::query()->whereKey($quiz->id)->exists())->toBeTrue();

    QuizAttempt::query()->delete();
    $this->deleteJson("{$items}/{$quiz->id}")->assertNoContent();
    expect(QuizQuestion::query()->where('module_item_id', $quiz->id)->count())->toBe(0);
});

/* ---- access ---- */

test('permissions: programme editors change quizzes, read-only roles only read, others are refused', function (): void {
    $question = QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id]);
    $writes = [
        ['PUT', quizAdminPath(), ['pass_percent' => 50]],
        ['POST', quizAdminPath(null, '/questions'), quizQuestionPayload()],
        ['PUT', quizAdminPath(null, '/questions/order'), ['question_ids' => [$question->id]]],
        ['PUT', quizAdminPath(null, "/questions/{$question->id}"), quizQuestionPayload()],
        ['DELETE', quizAdminPath(null, "/questions/{$question->id}"), []],
    ];

    // Can read but not write: admissions officers hold programmes.view only.
    Sanctum::actingAs(userWithRole('admissions-officer'));
    $this->getJson(quizAdminPath())->assertOk();
    foreach ($writes as [$method, $url, $body]) {
        $this->json($method, $url, $body)->assertForbidden();
    }

    foreach (['finance-officer', 'hub-manager', 'instructor', 'student'] as $role) {
        Sanctum::actingAs(userWithRole($role));
        $this->getJson(quizAdminPath())->assertForbidden();

        foreach ($writes as [$method, $url, $body]) {
            $this->json($method, $url, $body)->assertForbidden();
        }
    }

    app('auth')->forgetGuards();
    $this->getJson(quizAdminPath())->assertUnauthorized();

    // Nothing changed.
    expect($this->quiz->refresh()->pass_percent)->toBeNull()->and(QuizQuestion::query()->count())->toBe(1);
});
