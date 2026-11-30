<?php

declare(strict_types=1);

use App\Enums\ClassroomPostType;
use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function classroomUrl(Cohort $cohort, string $suffix = ''): string
{
    return "/api/v1/admin/cohorts/{$cohort->id}/classroom/posts{$suffix}";
}

test('staff can like and unlike any post, toggling the count and liked_by_me', function (): void {
    $staff = actingAsRole('support');
    $cohort = Cohort::factory()->create();
    $post = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);
    $url = classroomUrl($cohort, "/{$post->id}/like");

    $this->postJson($url)->assertOk()
        ->assertJsonPath('data.likes_count', 1)
        ->assertJsonPath('data.liked_by_me', true);

    $this->postJson($url)->assertOk()
        ->assertJsonPath('data.likes_count', 0)
        ->assertJsonPath('data.liked_by_me', false);

    expect(auditCount('classroom.post_liked', $staff->id))->toBe(1)
        ->and(auditCount('classroom.post_unliked', $staff->id))->toBe(1);
});

test('like requires classrooms.like permission', function (): void {
    $cohort = Cohort::factory()->create();
    $post = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);

    actingAsUserWithPermission(['admin.access', 'classrooms.view-any', 'classrooms.post']);
    $this->postJson(classroomUrl($cohort, "/{$post->id}/like"))->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'classrooms.like']);
    $this->postJson(classroomUrl($cohort, "/{$post->id}/like"))->assertOk();
});

test('the list includes liked_by_me scoped to the caller', function (): void {
    $staff = actingAsRole('support');
    $cohort = Cohort::factory()->create();
    $liked = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);
    $notLiked = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);
    ClassroomLike::factory()->create(['classroom_post_id' => $liked->id, 'user_id' => $staff->id]);

    $data = collect($this->getJson(classroomUrl($cohort))->assertOk()->json('data'));

    expect($data->firstWhere('id', $liked->id)['liked_by_me'])->toBeTrue()
        ->and($data->firstWhere('id', $notLiked->id)['liked_by_me'])->toBeFalse();
});

test('staff post and reply, labelled as admin', function (): void {
    $staff = actingAsRole('support');
    $cohort = Cohort::factory()->create();

    $post = $this->postJson(classroomUrl($cohort), ['type' => 'announcement', 'body' => 'Class moves to 10am'])
        ->assertCreated()
        ->assertJsonPath('data.posted_as_admin', true)
        ->assertJsonPath('data.label', 'Admin')
        ->assertJsonPath('data.author.id', $staff->id)
        ->json('data.id');

    // A reply takes its parent's type.
    $this->postJson(classroomUrl($cohort), ['parent_id' => $post, 'body' => 'Room 2'])
        ->assertCreated()->assertJsonPath('data.type', 'announcement');

    $this->postJson(classroomUrl($cohort), ['body' => 'No type'])->assertJsonValidationErrors(['type']);

    $elsewhere = ClassroomPost::factory()->create();
    $this->postJson(classroomUrl($cohort), ['parent_id' => $elsewhere->id, 'body' => 'x'])->assertJsonValidationErrors(['parent_id']);

    expect(auditCount('classroom.post_created', $staff->id))->toBe(2);
});

test('the admin list shows every post of the cohort only, removed ones included', function (): void {
    actingAsRole('support');
    $cohort = Cohort::factory()->create();
    $visible = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);
    $removed = ClassroomPost::factory()->create(['cohort_id' => $cohort->id, 'removed_at' => now()]);
    ClassroomLike::factory()->create(['classroom_post_id' => $visible->id]);
    ClassroomPost::factory()->create();

    $data = collect($this->getJson(classroomUrl($cohort))->assertOk()->json('data'));

    expect($data->pluck('id')->sort()->values()->all())->toBe(collect([$visible->id, $removed->id])->sort()->values()->all())
        ->and($data->firstWhere('id', $visible->id)['likes_count'])->toBe(1);
});

test('pin and remove need their own permissions', function (): void {
    $cohort = Cohort::factory()->create();
    $post = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);
    $pin = classroomUrl($cohort, "/{$post->id}/pin");
    $unpin = classroomUrl($cohort, "/{$post->id}/unpin");
    $remove = classroomUrl($cohort, "/{$post->id}");

    actingAsUserWithPermission(['admin.access', 'classrooms.view-any', 'classrooms.post']);
    $this->postJson($pin)->assertForbidden();
    $this->postJson($unpin)->assertForbidden();
    $this->deleteJson($remove)->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'classrooms.pin']);
    $this->postJson($pin)->assertOk()->assertJsonPath('data.pinned', true);
    $this->postJson($unpin)->assertOk()->assertJsonPath('data.pinned', false);
    $this->deleteJson($remove)->assertForbidden();
    $this->getJson(classroomUrl($cohort))->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'classrooms.remove']);
    $this->postJson($pin)->assertForbidden();
    $this->deleteJson($remove)->assertOk()->assertJsonPath('data.removed', true);
});

test('default roles: support and admissions moderate, finance and content do not', function (string $role, bool $allowed): void {
    actingAsRole($role);
    $cohort = Cohort::factory()->create();
    $post = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);

    $this->postJson(classroomUrl($cohort, "/{$post->id}/pin"))->assertStatus($allowed ? 200 : 403);
    $this->deleteJson(classroomUrl($cohort, "/{$post->id}"))->assertStatus($allowed ? 200 : 403);
})->with([
    ['support', true],
    ['admissions-officer', true],
    ['finance-officer', false],
    ['content-manager', false],
]);

test('moderation is audited once per change and removal keeps the record', function (): void {
    $staff = actingAsRole('support');
    $cohort = Cohort::factory()->create();
    $post = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);
    $url = classroomUrl($cohort, "/{$post->id}");

    $this->postJson("{$url}/pin")->assertOk();
    $this->postJson("{$url}/pin")->assertOk();
    $this->postJson("{$url}/unpin")->assertOk();
    $this->postJson("{$url}/pin")->assertOk();
    $this->deleteJson($url, ['reason' => 'Off topic'])->assertOk()
        ->assertJsonPath('data.pinned', false)->assertJsonPath('data.remove_reason', 'Off topic');
    $this->deleteJson($url)->assertOk();
    $this->postJson("{$url}/pin")->assertConflict();

    expect(auditCount('classroom.post_pinned', $staff->id))->toBe(2)
        ->and(auditCount('classroom.post_unpinned', $staff->id))->toBe(1)
        ->and(auditCount('classroom.post_removed', $staff->id))->toBe(1)
        ->and($post->refresh()->body)->not->toBe('');
});

test('replies cannot be pinned and a post is reachable only through its own cohort', function (): void {
    actingAsRole('support');
    $cohort = Cohort::factory()->create();
    $parent = ClassroomPost::factory()->create(['cohort_id' => $cohort->id]);
    $reply = ClassroomPost::factory()->create(['cohort_id' => $cohort->id, 'parent_id' => $parent->id]);
    $other = ClassroomPost::factory()->create();

    $this->postJson(classroomUrl($cohort, "/{$reply->id}/pin"))->assertConflict();
    $this->postJson(classroomUrl($cohort, "/{$other->id}/pin"))->assertNotFound();
    $this->deleteJson(classroomUrl($cohort, "/{$other->id}"))->assertNotFound();
});

test('an attachment is private and downloadable with the classroom permission', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    actingAsRole('support');
    $cohort = Cohort::factory()->create();

    $response = $this->post(
        classroomUrl($cohort),
        ['type' => 'discussion', 'body' => 'Notes', 'attachment' => UploadedFile::fake()->image('n.png')],
        ['Accept' => 'application/json'],
    )->assertCreated();

    $media = MediaAsset::query()->findOrFail($response->json('data.attachment.id'));
    expect($media->disk)->toBe('local');
    Storage::disk('public')->assertMissing($media->path);

    // Support has no media library access, only the classroom.
    $this->get((string) $response->json('data.attachment.download_url'))->assertOk();
});

test('the classroom list searches, filters and sorts', function (): void {
    actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();
    $alpha = ClassroomPost::factory()->create([
        'cohort_id' => $cohort->id, 'type' => ClassroomPostType::Question, 'body' => 'Alphaword',
        'created_at' => now()->subDays(3),
    ]);
    $pinned = ClassroomPost::factory()->create([
        'cohort_id' => $cohort->id, 'type' => ClassroomPostType::Announcement,
        'pinned_at' => now(), 'removed_at' => null, 'created_at' => now()->subDays(2),
    ]);
    $reply = ClassroomPost::factory()->create([
        'cohort_id' => $cohort->id, 'parent_id' => $alpha->id, 'removed_at' => now(), 'created_at' => now()->subDay(),
    ]);
    $ids = fn (string $query): array => array_column((array) $this->getJson(classroomUrl($cohort)."?{$query}")->assertOk()->json('data'), 'id');

    expect($ids('')[0])->toBe($pinned->id)
        ->and($ids('q=Alphaword'))->toBe([$alpha->id])
        ->and($ids('filter[type]=question'))->toBe([$alpha->id])
        ->and($ids("filter[parent_id]={$alpha->id}"))->toBe([$reply->id])
        ->and($ids('filter[replies]=true'))->toBe([$reply->id])
        ->and($ids('filter[pinned]=true'))->toBe([$pinned->id])
        ->and($ids('filter[removed]=true'))->toBe([$reply->id])
        ->and($ids('sort=created_at'))->toBe([$alpha->id, $pinned->id, $reply->id])
        ->and($ids('sort=-created_at'))->toBe([$reply->id, $pinned->id, $alpha->id])
        ->and($ids('sort=-pinned_at')[0])->toBe($pinned->id)
        ->and($ids('sort=pinned_at')[2])->toBe($pinned->id)
        ->and($ids('per_page=2'))->toHaveCount(2);
});
