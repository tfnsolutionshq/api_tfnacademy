<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\ClassroomPostType;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\MediaAsset;
use App\Models\Permission;
use App\Models\Programme;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

const ROOM = '/api/v1/student/classroom';

beforeEach(function (): void {
    seedRolesAndPermissions();
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'UTC'));

    $this->programme = Programme::factory()->create();
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort A']);
    $this->otherCohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort B']);

    $this->ada = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi', 'phone' => '08011112222']);
    $this->bola = userWithRole('student', ['email' => 'bola@gmail.com', 'name' => 'Bola Okafor', 'phone' => '08033334444']);
    $this->adaEnrolment = roomEnrolment($this->ada, $this->cohort);
    $this->bolaEnrolment = roomEnrolment($this->bola, $this->cohort);
    $this->staff = userWithRole('support', ['name' => 'Ngozi Staff']);

    Sanctum::actingAs($this->ada);
});

function roomEnrolment(User $user, Cohort $cohort, EnrolmentStatus $status = EnrolmentStatus::Active): Enrolment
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
function roomPost(Cohort $cohort, ?User $author, array $attributes = []): ClassroomPost
{
    return ClassroomPost::factory()->create([
        'cohort_id' => $cohort->id,
        'author_id' => $author?->id,
        'created_at' => now()->subMinutes(10),
        ...$attributes,
    ]);
}

function roomReply(ClassroomPost $post, ?User $author, string $body = 'A reply', int $minutesAgo = 5): ClassroomPost
{
    return ClassroomPost::factory()->create([
        'cohort_id' => $post->cohort_id, 'parent_id' => $post->id, 'author_id' => $author?->id, 'type' => $post->type,
        'body' => $body, 'created_at' => now()->subMinutes($minutesAgo),
    ]);
}

/** @return list<string> */
function roomBodies(array $json): array
{
    return array_column($json['data'], 'body');
}

function roomWithoutPermission(User $user, string $permission): void
{
    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo($permission);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Sanctum::actingAs(User::query()->findOrFail($user->id));
}

/* ---- reading ---- */

test('posts come pinned first then newest, with counts, latest replies and safe author names', function (): void {
    $old = roomPost($this->cohort, $this->bola, ['body' => 'Old one', 'created_at' => now()->subDays(2)]);
    $new = roomPost($this->cohort, $this->bola, ['body' => 'New one', 'created_at' => now()->subHour()]);
    $pinned = roomPost($this->cohort, $this->staff, ['body' => 'Welcome', 'type' => ClassroomPostType::Announcement, 'posted_as_admin' => true, 'pinned_at' => now()->subDay(), 'created_at' => now()->subDays(5)]);

    foreach (range(1, 5) as $n) {
        roomReply($new, $this->bola, "Reply {$n}", 60 - $n);
    }
    roomReply($new, $this->bola, 'Hidden reply', 1)->update(['removed_at' => now()]);
    ClassroomLike::factory()->create(['classroom_post_id' => $new->id, 'user_id' => $this->bola->id]);
    ClassroomLike::factory()->create(['classroom_post_id' => $new->id, 'user_id' => $this->ada->id]);

    $response = $this->getJson(ROOM.'/posts')->assertOk();
    $rows = $response->json('data');

    expect(roomBodies($response->json()))->toBe(['Welcome', 'New one', 'Old one'])
        ->and($rows[0])->toMatchArray(['pinned' => true, 'author' => ['name' => 'Ngozi Staff', 'is_staff' => true], 'is_mine' => false])
        ->and($rows[1])->toMatchArray([
            'type' => 'discussion', 'author' => ['name' => 'Bola O.', 'is_staff' => false], 'is_mine' => false,
            'likes_count' => 2, 'liked_by_me' => true, 'replies_count' => 5, 'pinned' => false,
        ])
        // The 3 latest replies, shown oldest first; the removed one is not counted or shown.
        ->and(array_column($rows[1]['replies'], 'body'))->toBe(['Reply 3', 'Reply 4', 'Reply 5'])
        ->and($rows[2]['replies'])->toBe([]);

    // The full list of replies is on its own endpoint, oldest first, and paginated.
    $all = $this->getJson(ROOM."/posts/{$new->id}/replies")->assertOk();
    expect(roomBodies($all->json()))->toBe(['Reply 1', 'Reply 2', 'Reply 3', 'Reply 4', 'Reply 5'])
        ->and($all->json('meta.total'))->toBe(5);
    expect(roomBodies($this->getJson(ROOM."/posts/{$new->id}/replies?per_page=2&page=3")->json()))->toBe(['Reply 5']);
});

test('nothing about other members beyond a display name is ever returned', function (): void {
    $post = roomPost($this->cohort, $this->bola, ['body' => 'Hello']);
    roomReply($post, $this->bola, 'Thanks');
    roomPost($this->cohort, $this->staff, ['body' => 'Staff note', 'posted_as_admin' => true]);

    $raw = $this->getJson(ROOM.'/posts')->assertOk()->getContent().$this->getJson(ROOM."/posts/{$post->id}")->getContent();

    foreach (['bola@gmail.com', '08033334444', $this->bola->id, $this->staff->id, 'Okafor', 'remove_reason', 'removed_by', 'attachment_media_asset_id', 'pinned_by', 'author_id'] as $secret) {
        expect($raw)->not->toContain($secret);
    }
});

test('removed posts disappear with their replies, and so does the thread of a removed post', function (): void {
    $gone = roomPost($this->cohort, $this->bola, ['body' => 'Removed by staff', 'removed_at' => now(), 'removed_by' => $this->staff->id, 'remove_reason' => 'Off topic']);
    $reply = roomReply($gone, $this->bola, 'Under a removed post');
    $kept = roomPost($this->cohort, $this->bola, ['body' => 'Kept']);
    $badReply = roomReply($kept, $this->bola, 'Removed reply');
    $badReply->update(['removed_at' => now()]);

    expect(roomBodies($this->getJson(ROOM.'/posts')->json()))->toBe(['Kept']);

    $this->getJson(ROOM."/posts/{$gone->id}")->assertNotFound();
    $this->getJson(ROOM."/posts/{$reply->id}")->assertNotFound();
    $this->getJson(ROOM."/posts/{$badReply->id}")->assertNotFound();
    $this->getJson(ROOM."/posts/{$gone->id}/replies")->assertNotFound();
    $this->putJson(ROOM."/posts/{$reply->id}/like")->assertNotFound();
});

test('a post of another cohort is never listed or reachable: the same 404 as a missing one', function (): void {
    roomPost($this->cohort, $this->bola, ['body' => 'Mine to see']);
    $theirs = roomPost($this->otherCohort, userWithRole('student', ['email' => 'chi@gmail.com']), ['body' => 'Other cohort']);
    $theirReply = roomReply($theirs, null, 'Other reply');

    expect(roomBodies($this->getJson(ROOM.'/posts')->json()))->toBe(['Mine to see']);
    $this->getJson(ROOM."/posts?cohort_id={$this->otherCohort->id}")->assertNotFound();

    $missing = fake()->uuid();
    $responses = [
        ['get', ROOM."/posts/{$theirs->id}", ROOM."/posts/{$missing}", []],
        ['get', ROOM."/posts/{$theirs->id}/replies", ROOM."/posts/{$missing}/replies", []],
        ['post', ROOM."/posts/{$theirs->id}/replies", ROOM."/posts/{$missing}/replies", ['body' => 'Hi']],
        ['put', ROOM."/posts/{$theirs->id}/like", ROOM."/posts/{$missing}/like", []],
        ['delete', ROOM."/posts/{$theirs->id}/like", ROOM."/posts/{$missing}/like", []],
        ['delete', ROOM."/posts/{$theirs->id}", ROOM."/posts/{$missing}", []],
        ['get', ROOM."/posts/{$theirReply->id}", ROOM."/posts/{$missing}", []],
    ];

    foreach ($responses as [$method, $foreign, $absent, $data]) {
        $a = $this->json($method, $foreign, $data)->assertNotFound();
        $b = $this->json($method, $absent, $data)->assertNotFound();
        expect($a->json())->toBe($b->json());
    }

    expect(ClassroomLike::query()->count())->toBe(0)->and(ClassroomPost::query()->where('cohort_id', $this->otherCohort->id)->count())->toBe(2);

    // A signed attachment link for a foreign post is refused too.
    $media = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/classroom/x.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 5]);
    Storage::disk('local')->put('uploads/classroom/x.pdf', 'pdf');
    $theirs->update(['attachment_media_asset_id' => $media->id]);
    $link = URL::temporarySignedRoute('student.signed.classroom.attachment', now()->addMinutes(5), ['post' => $theirs->id, 'u' => $this->ada->id]);
    $this->get($link)->assertForbidden();
});

test('a learner with no readable place gets NO_ACTIVE_COHORT, and withdrawn or unpaid places see nothing', function (): void {
    roomPost($this->cohort, $this->bola, ['body' => 'Hi']);

    foreach ([EnrolmentStatus::Withdrawn, EnrolmentStatus::Paid, EnrolmentStatus::AwaitingPayment] as $status) {
        $this->adaEnrolment->update(['status' => $status]);
        $this->getJson(ROOM.'/posts')->assertStatus(409)->assertJsonPath('code', 'NO_ACTIVE_COHORT');
        $this->getJson(ROOM."/posts?cohort_id={$this->cohort->id}")->assertNotFound();
        $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Hello?'])->assertStatus(409);
    }

    expect(ClassroomPost::query()->count())->toBe(1);
});

test('a finished cohort stays readable but cannot be written to', function (): void {
    $post = roomPost($this->cohort, $this->ada, ['body' => 'My old post']);
    $other = roomPost($this->cohort, $this->bola, ['body' => 'Bola old post']);
    $this->adaEnrolment->update(['status' => EnrolmentStatus::Completed]);

    expect(roomBodies($this->getJson(ROOM.'/posts')->json()))->toContain('My old post', 'Bola old post');
    $this->getJson(ROOM."/posts/{$other->id}/replies")->assertOk();

    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Still there?'])->assertForbidden();
    $this->postJson(ROOM."/posts/{$other->id}/replies", ['body' => 'Hi'])->assertForbidden();
    $this->putJson(ROOM."/posts/{$other->id}/like")->assertForbidden();
    $this->deleteJson(ROOM."/posts/{$post->id}")->assertForbidden();

    expect(ClassroomPost::query()->count())->toBe(2)->and($post->refresh()->removed_at)->toBeNull();
});

test('a learner in two cohorts picks one with cohort_id and reads only that one', function (): void {
    roomEnrolment($this->ada, $this->otherCohort);
    roomPost($this->cohort, $this->bola, ['body' => 'In A']);
    roomPost($this->otherCohort, userWithRole('student', ['email' => 'chi@gmail.com']), ['body' => 'In B']);

    expect(roomBodies($this->getJson(ROOM."/posts?cohort_id={$this->cohort->id}")->json()))->toBe(['In A'])
        ->and(roomBodies($this->getJson(ROOM."/posts?cohort_id={$this->otherCohort->id}")->json()))->toBe(['In B']);

    $this->postJson(ROOM.'/posts', ['cohort_id' => $this->otherCohort->id, 'type' => 'question', 'body' => 'Question for B'])->assertCreated()
        ->assertJsonPath('data.cohort_id', $this->otherCohort->id);
});

test('search, filters, sort and pagination use the shared list rules', function (): void {
    roomPost($this->cohort, $this->ada, ['body' => 'How do loops work', 'type' => ClassroomPostType::Question, 'created_at' => now()->subHours(3)]);
    roomPost($this->cohort, $this->bola, ['body' => 'Share your projects', 'type' => ClassroomPostType::Discussion, 'created_at' => now()->subHours(2)]);
    roomPost($this->cohort, $this->staff, ['body' => 'Class is moved', 'type' => ClassroomPostType::Announcement, 'posted_as_admin' => true, 'created_at' => now()->subHour()]);

    expect(roomBodies($this->getJson(ROOM.'/posts?q=loops')->json()))->toBe(['How do loops work'])
        ->and(roomBodies($this->getJson(ROOM.'/posts?filter[type]=announcement')->json()))->toBe(['Class is moved'])
        ->and(roomBodies($this->getJson(ROOM.'/posts?filter[type]=question')->json()))->toBe(['How do loops work'])
        ->and(roomBodies($this->getJson(ROOM.'/posts?filter[mine]=true')->json()))->toBe(['How do loops work'])
        ->and(roomBodies($this->getJson(ROOM.'/posts?filter[mine]=false')->json()))->toBe(['Class is moved', 'Share your projects'])
        ->and(roomBodies($this->getJson(ROOM.'/posts?sort=created_at')->json()))->toBe(['How do loops work', 'Share your projects', 'Class is moved']);

    foreach (['filter[author]=x', 'filter[mine]=maybe', 'sort=body', 'sort=-likes_count', 'per_page=0', 'per_page=101', 'per_page=abc', 'page=0'] as $bad) {
        $this->getJson(ROOM."/posts?{$bad}")->assertUnprocessable();
    }

    $post = ClassroomPost::query()->firstOrFail();
    foreach (['filter[x]=1', 'sort=body', 'per_page=101', 'page=0'] as $bad) {
        $this->getJson(ROOM."/posts/{$post->id}/replies?{$bad}")->assertUnprocessable();
    }

    expect($this->getJson(ROOM.'/posts?per_page=2')->json('data'))->toHaveCount(2)
        ->and($this->getJson(ROOM.'/posts?per_page=2&page=2')->json('data'))->toHaveCount(1);
});

test('a pinned post stays on top whatever the sort', function (): void {
    roomPost($this->cohort, $this->bola, ['body' => 'Newest', 'created_at' => now()->subMinute()]);
    roomPost($this->cohort, $this->staff, ['body' => 'Pinned old', 'posted_as_admin' => true, 'pinned_at' => now(), 'created_at' => now()->subYear()]);

    expect(roomBodies($this->getJson(ROOM.'/posts?sort=created_at')->json()))->toBe(['Pinned old', 'Newest'])
        ->and(roomBodies($this->getJson(ROOM.'/posts?sort=-created_at')->json()))->toBe(['Pinned old', 'Newest']);
});

test('the list makes a fixed number of queries however many posts, replies and likes there are', function (): void {
    $measure = function (int $posts): int {
        ClassroomPost::query()->delete();
        $others = User::factory()->count(2)->create();

        foreach (range(1, $posts) as $n) {
            $post = roomPost($this->cohort, $n % 2 === 0 ? $this->bola : $this->staff, ['body' => "Post {$n}", 'posted_as_admin' => $n % 2 !== 0]);
            foreach (range(1, 4) as $r) {
                roomReply($post, $others[$r % 2], "Reply {$r}", $r);
            }
            ClassroomLike::factory()->create(['classroom_post_id' => $post->id, 'user_id' => $others[0]->id]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(ROOM.'/posts')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $this->getJson(ROOM.'/posts')->assertOk(); // warm the permission cache
    expect($measure(10))->toBe($measure(2));
});

/* ---- posting ---- */

test('a learner can post a question or a discussion, and it is theirs, not staff', function (): void {
    foreach (['question', 'discussion'] as $type) {
        $response = $this->postJson(ROOM.'/posts', ['type' => $type, 'body' => "A {$type} for the class"])->assertCreated();

        expect($response->json('data'))->toMatchArray([
            'type' => $type, 'body' => "A {$type} for the class", 'is_mine' => true, 'pinned' => false,
            'author' => ['name' => 'Ada O.', 'is_staff' => false], 'replies_count' => 0, 'likes_count' => 0, 'liked_by_me' => false,
            'cohort_id' => $this->cohort->id, 'parent_id' => null, 'attachment' => null,
        ]);
    }

    $row = ClassroomPost::query()->where('type', 'question')->firstOrFail();
    expect($row->posted_as_admin)->toBeFalse()
        ->and($row->author_id)->toBe($this->ada->id)
        ->and($row->pinned_at)->toBeNull();

    // Staff see it too, unlabelled.
    actingAsRole('admin');
    $admin = $this->getJson("/api/v1/admin/cohorts/{$this->cohort->id}/classroom/posts")->assertOk();
    expect(collect($admin->json('data'))->firstWhere('id', $row->id))->toMatchArray(['posted_as_admin' => false, 'label' => null]);
});

test('a student cannot post an announcement, or anything that is not a question or discussion', function (): void {
    foreach (['announcement', 'Announcement', 'notice', '', null, ['x']] as $type) {
        $this->postJson(ROOM.'/posts', ['type' => $type, 'body' => 'Big news'])->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    // Refused requests count towards the posting limit too, so let the minute pass.
    $this->travel(61)->seconds();
    $this->postJson(ROOM.'/posts', ['body' => 'No type'])->assertUnprocessable()->assertJsonValidationErrors('type');

    // Flags that would make a post staff-like are ignored, not honoured.
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Sneaky', 'posted_as_admin' => true, 'pinned_at' => now()->toDateTimeString(), 'author_id' => $this->bola->id, 'cohort_id' => $this->cohort->id])->assertCreated();
    $row = ClassroomPost::query()->where('body', 'Sneaky')->firstOrFail();
    expect($row->posted_as_admin)->toBeFalse()->and($row->pinned_at)->toBeNull()->and($row->author_id)->toBe($this->ada->id);

    expect(ClassroomPost::query()->where('type', 'announcement')->count())->toBe(0);
});

test('a post cannot go into someone else\'s cohort', function (): void {
    $this->postJson(ROOM.'/posts', ['cohort_id' => $this->otherCohort->id, 'type' => 'question', 'body' => 'Wrong room'])->assertNotFound();

    expect(ClassroomPost::query()->count())->toBe(0);
});

test('the text is checked and cleaned: length limits, blank text, control characters', function (): void {
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => ''])->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => "   \n\t "])->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => "\x00\x07\x1B"])->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => str_repeat('a', 2001)])->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->travel(61)->seconds(); // refused requests count towards the posting limit too
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => ['x']])->assertUnprocessable();
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => str_repeat('é', 2000)])->assertCreated();

    $clean = $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => "  Line one\r\nLine\x00 two\x07\r  \n"])->assertCreated();
    expect($clean->json('data.body'))->toBe("Line one\nLine two");

    // A reply has a smaller limit.
    $post = roomPost($this->cohort, $this->bola);
    $this->postJson(ROOM."/posts/{$post->id}/replies", ['body' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->postJson(ROOM."/posts/{$post->id}/replies", ['body' => str_repeat('a', 1000)])->assertCreated();
});

test('a script payload is stored as typed text and only ever returned as a JSON string', function (): void {
    $payload = '<script>alert("xss")</script><img src=x onerror=alert(1)> & "quotes" \'single\' `code` </textarea>';

    $created = $this->postJson(ROOM.'/posts', ['type' => 'discussion', 'body' => $payload])->assertCreated();
    $id = $created->json('data.id');

    // Stored exactly as typed (code snippets are legitimate in a coding class) ...
    expect(ClassroomPost::query()->findOrFail($id)->body)->toBe($payload)
        ->and($created->json('data.body'))->toBe($payload);

    // ... and always delivered as JSON text, never as a page.
    foreach ([ROOM.'/posts', ROOM."/posts/{$id}"] as $url) {
        $response = $this->getJson($url)->assertOk();
        expect($response->headers->get('Content-Type'))->toStartWith('application/json')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    }

    // The same applies to replies, and to the payload in the cohort search.
    $this->postJson(ROOM."/posts/{$id}/replies", ['body' => $payload])->assertCreated()->assertJsonPath('data.body', $payload);
    expect($this->getJson(ROOM.'/posts?q='.urlencode('<script>'))->json('data.0.body'))->toBe($payload);
});

test('sending the same text again at once gives the first post back; later it is a new post', function (): void {
    $first = $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Double click'])->assertCreated();
    $again = $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Double click'])->assertOk();

    expect($again->json('data.id'))->toBe($first->json('data.id'))->and(ClassroomPost::query()->count())->toBe(1);

    $this->travel(31)->seconds();
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Double click'])->assertCreated();
    expect(ClassroomPost::query()->count())->toBe(2);

    // The same text elsewhere (another thread, another learner) is not a repeat.
    $post = roomPost($this->cohort, $this->bola);
    $this->postJson(ROOM."/posts/{$post->id}/replies", ['body' => 'Double click'])->assertCreated();
    Sanctum::actingAs($this->bola);
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Double click'])->assertCreated();
    expect(ClassroomPost::query()->count())->toBe(5);
});

test('posting and replying are audited with the learner as actor, and never log the text', function (): void {
    $post = $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'A very private worry about my grade'])->assertCreated()->json('data.id');
    $this->postJson(ROOM."/posts/{$post}/replies", ['body' => 'Another private sentence'])->assertCreated();
    $this->deleteJson(ROOM."/posts/{$post}")->assertNoContent();

    foreach (['classroom.student_post_created', 'classroom.student_reply_created', 'classroom.student_post_deleted'] as $action) {
        expect(AuditLog::query()->where('action', $action)->where('actor_id', $this->ada->id)->count())->toBe(1);
    }

    expect(json_encode(AuditLog::query()->where('action', 'like', 'classroom.student_%')->get()->toArray()))
        ->not->toContain('private worry')->not->toContain('private sentence');
});

/* ---- replies ---- */

test('a reply takes its parent type; under an announcement it is a discussion; a reply to a reply is not possible', function (): void {
    $question = roomPost($this->cohort, $this->bola, ['type' => ClassroomPostType::Question]);
    $announcement = roomPost($this->cohort, $this->staff, ['type' => ClassroomPostType::Announcement, 'posted_as_admin' => true]);

    $this->postJson(ROOM."/posts/{$question->id}/replies", ['body' => 'My answer'])->assertCreated()
        ->assertJsonPath('data.type', 'question')->assertJsonPath('data.parent_id', $question->id)->assertJsonPath('data.is_mine', true)
        ->assertJsonMissingPath('data.replies');
    $reply = $this->postJson(ROOM."/posts/{$announcement->id}/replies", ['body' => 'Thanks for the update'])->assertCreated()
        ->assertJsonPath('data.type', 'discussion');

    $this->postJson(ROOM."/posts/{$reply->json('data.id')}/replies", ['body' => 'Nested'])->assertNotFound();

    expect(ClassroomPost::query()->where('type', 'announcement')->count())->toBe(1)
        ->and(ClassroomPost::query()->where('parent_id', $announcement->id)->firstOrFail()->posted_as_admin)->toBeFalse();
    $this->getJson(ROOM.'/posts')->assertJsonPath('data.0.replies_count', 1);
});

/* ---- likes ---- */

test('liking is one per learner per post, liking twice changes nothing, and unliking is idempotent', function (): void {
    $post = roomPost($this->cohort, $this->bola);

    $this->putJson(ROOM."/posts/{$post->id}/like")->assertOk()->assertJsonPath('data.liked', true)->assertJsonPath('data.likes_count', 1);
    $this->putJson(ROOM."/posts/{$post->id}/like")->assertOk()->assertJsonPath('data.liked', true)->assertJsonPath('data.likes_count', 1);
    expect(ClassroomLike::query()->where('classroom_post_id', $post->id)->count())->toBe(1);

    Sanctum::actingAs($this->bola);
    $this->putJson(ROOM."/posts/{$post->id}/like")->assertOk()->assertJsonPath('data.likes_count', 2);
    $this->getJson(ROOM."/posts/{$post->id}")->assertJsonPath('data.likes_count', 2)->assertJsonPath('data.liked_by_me', true);

    Sanctum::actingAs($this->ada);
    $this->deleteJson(ROOM."/posts/{$post->id}/like")->assertOk()->assertJsonPath('data.liked', false)->assertJsonPath('data.likes_count', 1);
    $this->deleteJson(ROOM."/posts/{$post->id}/like")->assertOk()->assertJsonPath('data.likes_count', 1);
    $this->getJson(ROOM."/posts/{$post->id}")->assertJsonPath('data.liked_by_me', false);

    // Replies can be liked too. Likes are not audited.
    $reply = roomReply($post, $this->bola);
    $this->putJson(ROOM."/posts/{$reply->id}/like")->assertOk()->assertJsonPath('data.likes_count', 1);
    expect(AuditLog::query()->where('action', 'like', '%like%')->count())->toBe(0);
});

/* ---- deleting ---- */

test('a learner can delete their own post; it and its replies disappear, and the row is kept', function (): void {
    $mine = roomPost($this->cohort, $this->ada, ['body' => 'Mine', 'pinned_at' => now()]);
    $reply = roomReply($mine, $this->bola, 'Bola replies');
    roomPost($this->cohort, $this->bola, ['body' => 'Not mine']);

    $this->deleteJson(ROOM."/posts/{$mine->id}")->assertNoContent();

    $row = $mine->refresh();
    expect($row->removed_at)->not->toBeNull()->and($row->removed_by)->toBe($this->ada->id)->and($row->remove_reason)->toBeNull()->and($row->pinned_at)->toBeNull()
        ->and(roomBodies($this->getJson(ROOM.'/posts')->json()))->toBe(['Not mine']);
    $this->getJson(ROOM."/posts/{$reply->id}")->assertNotFound();

    // Deleting it again is the same 404 as any missing post.
    $this->deleteJson(ROOM."/posts/{$mine->id}")->assertNotFound();
});

test('a learner can delete their own reply, which leaves the post alone', function (): void {
    $post = roomPost($this->cohort, $this->bola, ['body' => 'Thread']);
    $reply = roomReply($post, $this->ada, 'My reply');

    $this->deleteJson(ROOM."/posts/{$reply->id}")->assertNoContent();

    expect(roomBodies($this->getJson(ROOM.'/posts')->json()))->toBe(['Thread'])
        ->and($this->getJson(ROOM."/posts/{$post->id}")->json('data.replies_count'))->toBe(0);
});

test('a learner cannot delete, pin or remove someone else\'s post, or anything staff wrote', function (): void {
    $theirs = roomPost($this->cohort, $this->bola, ['body' => 'Bola post']);
    $staffPost = roomPost($this->cohort, $this->staff, ['body' => 'Staff post', 'posted_as_admin' => true]);
    $staffAsAda = roomPost($this->cohort, $this->ada, ['body' => 'Written as admin', 'posted_as_admin' => true]);

    foreach ([$theirs, $staffPost, $staffAsAda] as $post) {
        $this->deleteJson(ROOM."/posts/{$post->id}")->assertForbidden();
        expect($post->refresh()->removed_at)->toBeNull();
    }

    // There is no way to pin or moderate from the student side.
    foreach (['pin', 'unpin', 'remove'] as $verb) {
        $this->postJson(ROOM."/posts/{$theirs->id}/{$verb}")->assertNotFound();
    }
    expect(AuditLog::query()->where('action', 'classroom.student_post_deleted')->count())->toBe(0);
});

/* ---- attachments ---- */

test('a learner can attach one image or PDF, stored privately, and download it with a signed link', function (): void {
    $response = $this->post(ROOM.'/posts', ['type' => 'question', 'body' => 'See my error', 'attachment' => UploadedFile::fake()->image('error.jpg', 200, 100)], ['Accept' => 'application/json'])->assertCreated();

    $attachment = $response->json('data.attachment');
    expect($attachment)->toHaveKeys(['kind', 'mime_type', 'size_bytes', 'url'])
        ->and($attachment['kind'])->toBe('image')
        ->and($attachment['mime_type'])->toBe('image/jpeg')
        ->and(array_keys($attachment))->not->toContain('path')
        ->and($response->getContent())->not->toContain('error.jpg')->not->toContain('uploads/');

    $media = MediaAsset::query()->firstOrFail();
    expect($media->disk)->toBe('local')->and(Storage::disk('local')->exists($media->path))->toBeTrue()
        ->and($media->path)->not->toContain('public');

    // Everyone in the cohort can open it; the file is served privately and cannot be sniffed or run.
    Sanctum::actingAs($this->bola);
    $list = $this->getJson(ROOM.'/posts')->assertOk();
    $download = $this->get($list->json('data.0.attachment.url'))->assertOk();
    expect($download->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($download->headers->get('Cache-Control'))->toContain('no-store')
        ->and($download->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($download->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")
        ->and($download->headers->get('Content-Disposition'))->toStartWith('inline');

    $pdf = $this->post(ROOM.'/posts', ['type' => 'discussion', 'body' => 'Notes', 'attachment' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
    expect($pdf->json('data.attachment.kind'))->toBe('pdf');
    expect($this->get($pdf->json('data.attachment.url'))->assertOk()->headers->get('Content-Disposition'))->toStartWith('attachment');

    // A reply can carry one too.
    $post = ClassroomPost::query()->where('type', 'question')->firstOrFail();
    $this->post(ROOM."/posts/{$post->id}/replies", ['body' => 'Looks like a typo', 'attachment' => UploadedFile::fake()->image('fix.png')], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.attachment.kind', 'image');
});

test('only images and PDFs up to the size limit are accepted, and nothing is kept for a refused post', function (): void {
    $bad = [
        UploadedFile::fake()->create('script.php', 1, 'text/x-php'),
        UploadedFile::fake()->create('page.html', 1, 'text/html'),
        UploadedFile::fake()->create('clip.mp4', 1, 'video/mp4'),
        UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf'),
        UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo 1;'),
    ];

    foreach ($bad as $file) {
        $this->post(ROOM.'/posts', ['type' => 'question', 'body' => 'With a file', 'attachment' => $file], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('attachment');
    }

    $this->travel(61)->seconds(); // refused requests count towards the posting limit too
    $this->post(ROOM.'/posts', ['type' => 'question', 'body' => 'Two files', 'attachment' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]], ['Accept' => 'application/json'])->assertUnprocessable();

    // An announcement attempt with a file stores nothing either.
    $this->post(ROOM.'/posts', ['type' => 'announcement', 'body' => 'x', 'attachment' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertUnprocessable();

    expect(MediaAsset::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('a repeated post does not keep the file that came with it', function (): void {
    $send = fn () => $this->post(ROOM.'/posts', ['type' => 'question', 'body' => 'Same again', 'attachment' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json']);

    $send()->assertCreated();
    $send()->assertOk();

    expect(ClassroomPost::query()->count())->toBe(1)->and(MediaAsset::query()->count())->toBe(1)->and(Storage::disk('local')->allFiles())->toHaveCount(1);
});

test('an attachment link is refused when it is tampered with, expired, or the access behind it has gone', function (): void {
    $created = $this->post(ROOM.'/posts', ['type' => 'question', 'body' => 'File', 'attachment' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated();
    $url = $created->json('data.attachment.url');
    $id = $created->json('data.id');

    $this->get($url)->assertOk();
    $this->get(str_replace($this->ada->id, $this->bola->id, $url))->assertForbidden();
    $this->get($url.'x')->assertForbidden();
    $this->get(URL::route('student.signed.classroom.attachment', ['post' => $id, 'u' => $this->ada->id]))->assertForbidden();

    // Expired.
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
    $this->travelBack();
    $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'UTC'));

    // Account or place gone.
    $fresh = fn () => URL::temporarySignedRoute('student.signed.classroom.attachment', now()->addMinutes(5), ['post' => $id, 'u' => $this->ada->id]);
    $this->get($fresh())->assertOk();

    $this->ada->forceFill(['must_change_password' => true])->save();
    $this->get($fresh())->assertForbidden();
    $this->ada->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    $this->get($fresh())->assertForbidden();
    $this->ada->forceFill(['is_active' => true])->save();

    $this->adaEnrolment->update(['status' => EnrolmentStatus::Withdrawn]);
    $this->get($fresh())->assertForbidden();
    $this->adaEnrolment->update(['status' => EnrolmentStatus::Active]);
    $this->get($fresh())->assertOk();

    ClassroomPost::query()->whereKey($id)->update(['removed_at' => now()]);
    $this->get($fresh())->assertForbidden();
    ClassroomPost::query()->whereKey($id)->update(['removed_at' => null]);

    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo('student-classroom.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->get($fresh())->assertForbidden();
});

test('a staff attachment on a post is downloadable by the cohort, and a post without a file is a 404', function (): void {
    Storage::disk('local')->put('uploads/classroom/staff.pdf', 'pdf');
    $media = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/classroom/staff.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 3]);
    $staffPost = roomPost($this->cohort, $this->staff, ['posted_as_admin' => true, 'attachment_media_asset_id' => $media->id]);
    $plain = roomPost($this->cohort, $this->bola);

    $link = fn (ClassroomPost $post) => URL::temporarySignedRoute('student.signed.classroom.attachment', now()->addMinutes(5), ['post' => $post->id, 'u' => $this->ada->id]);

    $this->get($link($staffPost))->assertOk();
    $this->get($link($plain))->assertNotFound();
    expect($this->getJson(ROOM."/posts/{$staffPost->id}")->json('data.attachment.url'))->toContain('signature=');
});

/* ---- limits ---- */

test('posting is rate limited per learner, replies share the limit, and other learners are unaffected', function (): void {
    $post = roomPost($this->cohort, $this->bola);

    foreach (range(1, 4) as $n) {
        $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => "Question {$n}"])->assertCreated();
    }
    foreach (range(1, 2) as $n) {
        $this->postJson(ROOM."/posts/{$post->id}/replies", ['body' => "Reply {$n}"])->assertCreated();
    }

    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'One too many'])->assertStatus(429);
    $this->postJson(ROOM."/posts/{$post->id}/replies", ['body' => 'Also too many'])->assertStatus(429);
    expect(ClassroomPost::query()->where('author_id', $this->ada->id)->count())->toBe(6);

    // Reading and liking are not part of that limit, and another learner has their own allowance.
    $this->getJson(ROOM.'/posts')->assertOk();
    $this->putJson(ROOM."/posts/{$post->id}/like")->assertOk();
    Sanctum::actingAs($this->bola);
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Bola can still post'])->assertCreated();

    // A minute later the learner can post again.
    Sanctum::actingAs($this->ada);
    $this->travel(61)->seconds();
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Back again'])->assertCreated();
});

test('there is also a daily posting limit', function (): void {
    foreach (range(1, 60) as $n) {
        $this->travel(11)->seconds();
        $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => "Daily {$n}"])->assertCreated();
    }

    $this->travel(11)->seconds();
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Daily 61'])->assertStatus(429);
});

test('file uploads have their own hourly limit', function (): void {
    foreach (range(1, 10) as $n) {
        $this->travel(61)->seconds();
        $this->post(ROOM.'/posts', ['type' => 'question', 'body' => "With file {$n}", 'attachment' => UploadedFile::fake()->image("a{$n}.jpg")], ['Accept' => 'application/json'])->assertCreated();
    }

    $this->travel(61)->seconds();
    $this->post(ROOM.'/posts', ['type' => 'question', 'body' => 'With file 11', 'attachment' => UploadedFile::fake()->image('a11.jpg')], ['Accept' => 'application/json'])->assertStatus(429);
    // A text-only post is still fine.
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Text only'])->assertCreated();
});

/* ---- access ---- */

test('guests get 401, other roles 403, a pending password change and a deactivated account are blocked', function (): void {
    $post = roomPost($this->cohort, $this->bola);
    $routes = [
        ['GET', ROOM.'/posts'],
        ['POST', ROOM.'/posts'],
        ['GET', ROOM."/posts/{$post->id}"],
        ['DELETE', ROOM."/posts/{$post->id}"],
        ['GET', ROOM."/posts/{$post->id}/replies"],
        ['POST', ROOM."/posts/{$post->id}/replies"],
        ['PUT', ROOM."/posts/{$post->id}/like"],
        ['DELETE', ROOM."/posts/{$post->id}/like"],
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

    $this->ada->forceFill(['must_change_password' => true])->save();
    Sanctum::actingAs($this->ada);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    $this->ada->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    Sanctum::actingAs($this->ada);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url, ['type' => 'question', 'body' => 'x'])->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
    }

    expect(ClassroomPost::query()->count())->toBe(1)->and(ClassroomLike::query()->count())->toBe(0);
});

test('each action needs its own permission', function (): void {
    $post = roomPost($this->cohort, $this->bola);

    roomWithoutPermission($this->ada, 'student-classroom.like');
    $this->putJson(ROOM."/posts/{$post->id}/like")->assertForbidden();
    $this->deleteJson(ROOM."/posts/{$post->id}/like")->assertForbidden();
    $this->getJson(ROOM.'/posts')->assertOk();
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'Still allowed'])->assertCreated();

    roomWithoutPermission($this->ada, 'student-classroom.post');
    $this->postJson(ROOM.'/posts', ['type' => 'question', 'body' => 'No longer'])->assertForbidden();
    $this->postJson(ROOM."/posts/{$post->id}/replies", ['body' => 'No'])->assertForbidden();
    $this->deleteJson(ROOM."/posts/{$post->id}")->assertForbidden();
    $this->getJson(ROOM.'/posts')->assertOk();

    roomWithoutPermission($this->ada, 'student-classroom.view');
    $this->getJson(ROOM.'/posts')->assertForbidden();
    $this->getJson(ROOM."/posts/{$post->id}")->assertForbidden();
    $this->getJson(ROOM."/posts/{$post->id}/replies")->assertForbidden();

    expect(Permission::query()->whereIn('name', ['student-classroom.view', 'student-classroom.post', 'student-classroom.like'])->count())->toBe(3);
});

test('the classroom permissions belong to the student role and are not in the staff catalogue', function (): void {
    foreach (['student-classroom.view', 'student-classroom.post', 'student-classroom.like'] as $name) {
        expect(Role::query()->where('name', 'student')->firstOrFail()->hasPermissionTo($name))->toBeTrue();

        foreach (['admin', 'admissions-officer', 'support', 'instructor'] as $role) {
            expect(Role::query()->where('name', $role)->firstOrFail()->hasPermissionTo($name))->toBeFalse();
        }
    }
});
