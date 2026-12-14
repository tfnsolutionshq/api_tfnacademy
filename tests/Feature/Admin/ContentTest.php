<?php

declare(strict_types=1);

use App\Enums\TalentAvailability;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CareerRole;
use App\Models\Faq;
use App\Models\MediaAsset;
use App\Models\Programme;
use App\Models\Role;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use App\Models\Video;
use App\Models\VideoCategory;
use Database\Seeders\AdminContentPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

const CONTENT = '/api/v1/admin/content';

/**
 * A valid create payload for a collection.
 *
 * @return array<string, mixed>
 */
function contentPayload(string $collection): array
{
    return match ($collection) {
        'blog' => [
            'title' => 'Learning to code in Awka',
            'excerpt' => 'A short guide.',
            'category_id' => BlogCategory::factory()->create()->id,
            'body' => [['type' => 'paragraph', 'text' => 'Start small.'], ['type' => 'list', 'items' => ['One', 'Two']]],
        ],
        'stories' => ['student_name' => 'Ada Obi', 'quote' => 'It changed my work.', 'programme_label' => 'Frontend'],
        'talent' => [
            'name' => 'Emeka Eze',
            'programme_id' => Programme::factory()->create()->id,
            'role_title' => 'Frontend developer',
            'skills' => ['HTML', 'CSS'],
            'availability' => TalentAvailability::OpenToContract->value,
            'bio' => 'Builds interfaces.',
            'signature_project' => 'A market app.',
        ],
        'careers' => [
            'title' => 'Teaching assistant',
            'department' => 'Teaching',
            'employment_type' => 'Part-time',
            'location' => 'Awka',
            'summary' => 'Help learners.',
            'responsibilities' => ['Support classes'],
            'requirements' => ['Patience'],
        ],
        'faqs' => ['question' => 'Do you offer weekend classes?', 'answer' => 'Yes.'],
        'videos' => ['title' => 'Inside the hub', 'category' => VideoCategory::query()->firstOrCreate(['name' => 'Tour'])->name],
    };
}

/**
 * Public URL that lists the collection.
 */
function publicList(string $collection): string
{
    return '/api/v1/'.['blog' => 'blog', 'stories' => 'testimonials', 'talent' => 'talent', 'careers' => 'careers/roles', 'faqs' => 'faqs', 'videos' => 'videos'][$collection];
}

function createContent(string $collection): string
{
    return (string) test()->postJson(CONTENT."/{$collection}", contentPayload($collection))->assertCreated()->json('data.id');
}

function uploadImage(string $collection, string $id): MediaAsset
{
    $response = test()->post(CONTENT."/{$collection}/{$id}/media", ['file' => UploadedFile::fake()->image('a.jpg', 40, 40)], ['Accept' => 'application/json'])
        ->assertOk();

    return MediaAsset::query()->findOrFail($response->json('data.media.id'));
}

function uploadVideo(string $id): MediaAsset
{
    $response = test()->post(CONTENT."/videos/{$id}/media", ['file' => UploadedFile::fake()->create('v.mp4', 64, 'video/mp4')], ['Accept' => 'application/json'])
        ->assertOk();

    return MediaAsset::query()->findOrFail($response->json('data.media.id'));
}

/**
 * Satisfies what a collection needs before it can be published.
 */
function makePublishable(string $collection, string $id): void
{
    if ($collection === 'talent') {
        test()->putJson(CONTENT."/talent/{$id}/consent", ['consent' => true, 'note' => 'Signed form on file'])->assertOk();
    }

    if ($collection === 'videos') {
        uploadVideo($id);
    }
}

/* ---- public visibility ---- */

test('drafts and unpublished content are never public', function (string $collection, string $auditKey): void {
    $admin = actingAsRole('content-manager');
    $id = createContent($collection);
    $ids = fn (): array => array_column((array) $this->getJson(publicList($collection))->assertOk()->json('data'), 'id');

    expect($this->getJson(CONTENT."/{$collection}/{$id}")->assertOk()->json('data.status'))->toBe('draft')
        ->and($ids())->not->toContain($id);

    makePublishable($collection, $id);
    $this->postJson(CONTENT."/{$collection}/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');
    expect($ids())->toContain($id);

    // Repeating changes nothing and records nothing.
    $this->postJson(CONTENT."/{$collection}/{$id}/publish")->assertOk();
    expect(auditCount("{$auditKey}.published", $admin->id))->toBe(1);

    $this->postJson(CONTENT."/{$collection}/{$id}/unpublish")->assertOk()->assertJsonPath('data.status', 'draft');
    expect($ids())->not->toContain($id);

    $this->patchJson(CONTENT."/{$collection}/{$id}", ['sort_order' => 3])->assertOk()->assertJsonPath('data.status', 'draft');

    $this->postJson(CONTENT."/{$collection}/{$id}/publish")->assertOk();
    $this->deleteJson(CONTENT."/{$collection}/{$id}")->assertNoContent();
    expect($ids())->not->toContain($id);
    $this->getJson(CONTENT."/{$collection}/{$id}")->assertNotFound();

    foreach (['created', 'updated', 'unpublished', 'deleted'] as $verb) {
        expect(auditCount("{$auditKey}.{$verb}", $admin->id))->toBe(1, "{$auditKey}.{$verb}");
    }
})->with([
    ['blog', 'blog'],
    ['stories', 'story'],
    ['talent', 'talent'],
    ['careers', 'careers'],
    ['faqs', 'faq'],
    ['videos', 'video'],
]);

test('an unpublished article, profile, role or video is a 404 on its public page', function (): void {
    $post = BlogPost::factory()->draft()->create();
    $profile = TalentProfile::factory()->unpublished()->create();
    $role = CareerRole::factory()->closed()->create();
    $video = Video::factory()->create();

    $this->getJson("/api/v1/blog/{$post->slug}")->assertNotFound();
    $this->getJson("/api/v1/talent/{$profile->code}")->assertNotFound();
    $this->getJson("/api/v1/careers/roles/{$role->code}")->assertNotFound();
    $this->getJson("/api/v1/videos/{$video->id}")->assertNotFound();
});

test('a future publish date schedules an article, and its cover stays private until then', function (): void {
    actingAsRole('content-manager');
    $id = createContent('blog');
    $media = uploadImage('blog', $id);

    $this->postJson(CONTENT."/blog/{$id}/publish", ['published_at' => now()->addDay()->toIso8601String()])
        ->assertOk()->assertJsonPath('data.status', 'scheduled')->assertJsonPath('data.cover_url', null);

    $slug = BlogPost::query()->findOrFail($id)->slug;
    $this->getJson("/api/v1/blog/{$slug}")->assertNotFound();
    Storage::disk('public')->assertMissing($media->path);

    $this->travel(2)->days();
    $this->artisan('blog:publish-scheduled')->assertSuccessful();

    expect($this->getJson("/api/v1/blog/{$slug}")->assertOk()->json('data.cover_url'))->toContain($media->path);
    Storage::disk('public')->assertExists($media->path);
});

/* ---- media ---- */

test('uploads are private until published and the public copy is withdrawn afterwards', function (string $collection): void {
    $admin = actingAsRole('content-manager');
    $id = createContent($collection);
    $first = uploadImage($collection, $id);

    expect($first->disk)->toBe('local');
    Storage::disk('local')->assertExists($first->path);
    Storage::disk('public')->assertMissing($first->path);

    makePublishable($collection, $id);
    $this->postJson(CONTENT."/{$collection}/{$id}/publish")->assertOk();
    Storage::disk('public')->assertExists($first->path);

    // Replacing removes the old file everywhere.
    $second = uploadImage($collection, $id);
    Storage::disk('public')->assertMissing($first->path);
    Storage::disk('local')->assertMissing($first->path);
    Storage::disk('public')->assertExists($second->path);

    $this->postJson(CONTENT."/{$collection}/{$id}/unpublish")->assertOk();
    Storage::disk('public')->assertMissing($second->path);
    Storage::disk('local')->assertExists($second->path);

    $this->postJson(CONTENT."/{$collection}/{$id}/publish")->assertOk();
    $this->deleteJson(CONTENT."/{$collection}/{$id}")->assertNoContent();
    Storage::disk('public')->assertMissing($second->path);

    $key = $collection === 'stories' ? 'story' : $collection;
    expect(auditCount("{$key}.media_uploaded", $admin->id))->toBe(2);
})->with(['blog', 'stories', 'talent']);

test('a video needs its file before publishing and the file is public only while published', function (): void {
    $admin = actingAsRole('content-manager');
    $id = createContent('videos');

    $this->postJson(CONTENT."/videos/{$id}/publish")->assertConflict();

    $media = uploadVideo($id);
    Storage::disk('public')->assertMissing($media->path);

    $this->postJson(CONTENT."/videos/{$id}/publish")->assertOk();
    expect($this->getJson("/api/v1/videos/{$id}")->assertOk()->json('data.video_url'))->toContain($media->path);
    Storage::disk('public')->assertExists($media->path);

    $this->postJson(CONTENT."/videos/{$id}/unpublish")->assertOk();
    Storage::disk('public')->assertMissing($media->path);
    expect(auditCount('video.media_uploaded', $admin->id))->toBe(1);
});

test('the public testimonial list carries the photo of a published story', function (): void {
    actingAsRole('content-manager');
    $id = createContent('stories');
    $media = uploadImage('stories', $id);
    $this->postJson(CONTENT."/stories/{$id}/publish")->assertOk();

    expect($this->getJson('/api/v1/testimonials')->json('data.0.photo_url'))->toContain($media->path);
});

test('each collection accepts only its own file kind, and a file in use cannot be deleted', function (): void {
    actingAsRole('content-manager');
    $post = createContent('blog');
    $video = createContent('videos');
    $headers = ['Accept' => 'application/json'];

    $this->post(CONTENT."/blog/{$post}/media", ['file' => UploadedFile::fake()->create('v.mp4', 10, 'video/mp4')], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $this->post(CONTENT."/videos/{$video}/media", ['file' => UploadedFile::fake()->image('a.jpg')], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    $media = uploadImage('blog', $post);
    $this->deleteJson("/api/v1/admin/files/{$media->id}")->assertConflict();
});

/* ---- talent consent ---- */

test('talent cannot be published without consent, not even by a super-admin', function (string $role): void {
    actingAsRole($role);
    $profile = TalentProfile::factory()->unpublished()->withoutConsent()->create();

    $this->postJson(CONTENT."/talent/{$profile->id}/publish")->assertConflict();

    expect($profile->refresh()->is_published)->toBeFalse();
    $this->getJson("/api/v1/talent/{$profile->code}")->assertNotFound();
})->with(['content-manager', 'super-admin']);

test('create and update cannot set consent or publication', function (): void {
    actingAsRole('content-manager');
    $forged = ['consent_given_at' => now()->toIso8601String(), 'consent' => true, 'is_published' => true];

    $id = (string) $this->postJson(CONTENT.'/talent', [...contentPayload('talent'), ...$forged])->assertCreated()->json('data.id');
    $this->patchJson(CONTENT."/talent/{$id}", $forged)->assertOk();

    $profile = TalentProfile::query()->findOrFail($id);
    expect($profile->consent_given_at)->toBeNull()->and($profile->is_published)->toBeFalse();
});

test('staff record written consent only for unlinked profiles, and withdrawal unpublishes', function (): void {
    $admin = actingAsRole('content-manager');
    $profile = TalentProfile::factory()->unpublished()->withoutConsent()->create();
    $url = CONTENT."/talent/{$profile->id}";

    $this->putJson("{$url}/consent", ['consent' => true])->assertUnprocessable()->assertJsonValidationErrors(['note']);
    $this->putJson("{$url}/consent", ['consent' => true, 'note' => 'Form 12'])->assertOk()->assertJsonPath('data.consent', true);
    $this->postJson("{$url}/publish")->assertOk();
    $this->getJson("/api/v1/talent/{$profile->code}")->assertOk();

    $this->putJson("{$url}/consent", ['consent' => false])->assertOk()->assertJsonPath('data.status', 'draft');
    $this->getJson("/api/v1/talent/{$profile->code}")->assertNotFound();

    // Consent again does not republish.
    $this->putJson("{$url}/consent", ['consent' => true, 'note' => 'Form 13'])->assertOk()->assertJsonPath('data.status', 'draft');

    expect(auditCount('talent.consent_given', $admin->id))->toBe(2)
        ->and(auditCount('talent.consent_withdrawn', $admin->id))->toBe(1);
});

test('a linked student toggles the same consent field and staff cannot override it', function (): void {
    $student = userWithRole('student');
    $admin = actingAsRole('content-manager');
    $profile = TalentProfile::factory()->unpublished()->withoutConsent()->create();
    $url = CONTENT."/talent/{$profile->id}";

    $this->patchJson($url, ['user_id' => $admin->id])->assertUnprocessable()->assertJsonValidationErrors(['user_id']);
    $this->patchJson($url, ['user_id' => $student->id])->assertOk();

    $this->putJson("{$url}/consent", ['consent' => true, 'note' => 'x'])->assertConflict();
    $this->patchJson($url, ['user_id' => null])->assertConflict();
    $this->postJson("{$url}/publish")->assertConflict();

    Sanctum::actingAs($student, ['*']);
    $this->getJson('/api/v1/me/talent-consent')->assertOk()->assertJsonPath('data.consent', false);
    $this->putJson('/api/v1/me/talent-consent', ['consent' => true])->assertOk()->assertJsonPath('data.is_published', false);
    expect($profile->refresh()->consent_given_at)->not->toBeNull();

    Sanctum::actingAs($admin, ['*']);
    $this->postJson("{$url}/publish")->assertOk();
    $media = uploadImage('talent', $profile->id);
    Storage::disk('public')->assertExists($media->path);

    Sanctum::actingAs($student, ['*']);
    $this->putJson('/api/v1/me/talent-consent', ['consent' => false])->assertOk()->assertJsonPath('data.is_published', false);

    $this->getJson("/api/v1/talent/{$profile->code}")->assertNotFound();
    Storage::disk('public')->assertMissing($media->path);
    expect(auditCount('talent.consent_withdrawn', $student->id))->toBe(1);
});

test('the consent endpoint is only for the signed-in owner of a profile', function (): void {
    TalentProfile::factory()->create(['user_id' => userWithRole('student')->id]);

    $this->getJson('/api/v1/me/talent-consent')->assertUnauthorized();
    $this->putJson('/api/v1/me/talent-consent', ['consent' => false])->assertUnauthorized();

    actingAsRole('student');
    $this->getJson('/api/v1/me/talent-consent')->assertNotFound();
    $this->putJson('/api/v1/me/talent-consent', ['consent' => false])->assertNotFound();

    $deactivated = userWithRole('student', ['is_active' => false]);
    Sanctum::actingAs($deactivated, ['*']);
    $this->getJson('/api/v1/me/talent-consent')->assertForbidden();
});

/* ---- rules and permissions ---- */

test('content input is validated', function (): void {
    actingAsRole('content-manager');
    $post = BlogPost::factory()->create();
    $role = CareerRole::factory()->create();

    $this->postJson(CONTENT.'/blog', [...contentPayload('blog'), 'slug' => 'categories'])->assertJsonValidationErrors(['slug']);
    $this->postJson(CONTENT.'/blog', [...contentPayload('blog'), 'body' => [['type' => 'script', 'text' => 'x']]])->assertJsonValidationErrors(['body.0.type']);
    $this->patchJson(CONTENT."/blog/{$post->id}", ['slug' => 'new-address'])->assertJsonValidationErrors(['slug']);
    $this->patchJson(CONTENT."/careers/{$role->id}", ['code' => 'other'])->assertJsonValidationErrors(['code']);
    $this->patchJson(CONTENT."/careers/{$role->id}", ['title' => ''])->assertJsonValidationErrors(['title']);
    $this->postJson(CONTENT.'/stories', ['student_name' => 'A', 'quote' => 'B'])->assertJsonValidationErrors(['programme_label']);
    $this->getJson(CONTENT.'/faqs/not-a-uuid')->assertNotFound();
    $this->getJson(CONTENT.'/faqs/'.fake()->uuid())->assertNotFound();
});

test('each content action needs exactly its own permission', function (string $collection, string $resource): void {
    actingAsRole('content-manager');
    $id = createContent($collection);
    makePublishable($collection, $id);

    $view = $collection === 'talent' ? 'talent.view' : "{$resource}.view-any";
    $publish = $collection === 'careers' ? 'careers.update' : "{$resource}.publish";

    $steps = [
        ['get', CONTENT."/{$collection}", "{$resource}.view-any", 200],
        ['get', CONTENT."/{$collection}/{$id}", $view, 200],
        ['patch', CONTENT."/{$collection}/{$id}", "{$resource}.update", 200],
        ['post', CONTENT."/{$collection}/{$id}/publish", $publish, 200],
        ['post', CONTENT."/{$collection}/{$id}/unpublish", $publish, 200],
        ['delete', CONTENT."/{$collection}/{$id}", "{$resource}.delete", 204],
    ];

    foreach ($steps as [$method, $url, $permission, $status]) {
        actingAsUserWithPermission(['admin.access']);
        $this->json($method, $url)->assertForbidden();

        actingAsUserWithPermission(['admin.access', $permission]);
        $this->json($method, $url)->assertStatus($status);
    }

    actingAsUserWithPermission(['admin.access', "{$resource}.create"]);
    $this->postJson(CONTENT."/{$collection}", contentPayload($collection))->assertCreated();
})->with([
    ['blog', 'blog'],
    ['stories', 'testimonials'],
    ['talent', 'talent'],
    ['careers', 'careers'],
    ['faqs', 'faqs'],
    ['videos', 'videos'],
]);

test('blog categories can be managed, but not deleted while they hold articles', function (): void {
    $admin = actingAsRole('content-manager');

    $id = (string) $this->postJson(CONTENT.'/blog-categories', ['name' => 'Alumni'])->assertCreated()->assertJsonPath('data.slug', 'alumni')->json('data.id');
    $this->postJson(CONTENT.'/blog-categories', ['name' => 'Alumni'])->assertJsonValidationErrors(['name']);
    $this->patchJson(CONTENT."/blog-categories/{$id}", ['name' => 'Graduates'])->assertOk()->assertJsonPath('data.slug', 'alumni');

    $post = BlogPost::factory()->create(['category_id' => $id]);
    $this->deleteJson(CONTENT."/blog-categories/{$id}")->assertConflict();
    $post->delete();
    $this->deleteJson(CONTENT."/blog-categories/{$id}")->assertNoContent();

    foreach (['created', 'updated', 'deleted'] as $verb) {
        expect(auditCount("blog.category_{$verb}", $admin->id))->toBe(1);
    }
});

test('a video icon is optional, saved, clearable and shown publicly', function (): void {
    actingAsRole('content-manager');
    $id = createContent('videos');

    $this->getJson(CONTENT."/videos/{$id}")->assertOk()->assertJsonPath('data.icon', null);
    $this->patchJson(CONTENT."/videos/{$id}", ['icon' => 'play-circle'])->assertOk()->assertJsonPath('data.icon', 'play-circle');
    $this->patchJson(CONTENT."/videos/{$id}", ['icon' => str_repeat('a', 101)])->assertJsonValidationErrors(['icon']);

    uploadVideo($id);
    $this->postJson(CONTENT."/videos/{$id}/publish")->assertOk();
    $this->getJson("/api/v1/videos/{$id}")->assertOk()->assertJsonPath('data.icon', 'play-circle');

    $this->patchJson(CONTENT."/videos/{$id}", ['icon' => null])->assertOk()->assertJsonPath('data.icon', null);
});

test('public video categories list only those with published videos, in order', function (): void {
    VideoCategory::factory()->create(['name' => 'Talks', 'sort_order' => 2]);
    VideoCategory::factory()->create(['name' => 'Tour', 'sort_order' => 1]);
    VideoCategory::factory()->create(['name' => 'Drafts only', 'sort_order' => 0]);
    VideoCategory::factory()->create(['name' => 'Empty', 'sort_order' => 3]);

    Video::factory()->count(2)->create(['category' => 'Tour', 'status' => 'published', 'public_path' => 'a.mp4']);
    Video::factory()->create(['category' => 'Talks', 'status' => 'published', 'public_path' => 'b.mp4']);
    Video::factory()->create(['category' => 'Drafts only']);

    $data = $this->getJson('/api/v1/video-categories')->assertOk()->json('data');

    expect(array_column($data, 'name'))->toBe(['Tour', 'Talks'])
        ->and(array_column($data, 'videos_count'))->toBe([2, 1]);
});

test('video categories can be managed, renaming updates videos, and used ones cannot be deleted', function (): void {
    $admin = actingAsRole('content-manager');

    $id = (string) $this->postJson(CONTENT.'/video-categories', ['name' => 'Tour'])->assertCreated()->assertJsonPath('data.videos_count', 0)->json('data.id');
    $this->postJson(CONTENT.'/video-categories', ['name' => 'Tour'])->assertJsonValidationErrors(['name']);

    $video = createContent('videos');
    $this->patchJson(CONTENT."/videos/{$video}", ['category' => 'Nope'])->assertJsonValidationErrors(['category']);

    $this->patchJson(CONTENT."/video-categories/{$id}", ['name' => 'Tours'])->assertOk()->assertJsonPath('data.videos_count', 1);
    expect(Video::query()->findOrFail($video)->category)->toBe('Tours');

    $this->deleteJson(CONTENT."/video-categories/{$id}")->assertConflict();
    $this->patchJson(CONTENT."/videos/{$video}", ['category' => null])->assertOk();
    $this->deleteJson(CONTENT."/video-categories/{$id}")->assertNoContent();
    expect(VideoCategory::query()->count())->toBe(0);

    foreach (['created', 'updated', 'deleted'] as $verb) {
        expect(auditCount("video.category_{$verb}", $admin->id))->toBe(1);
    }

    actingAsRole('support');
    $this->postJson(CONTENT.'/video-categories', ['name' => 'X'])->assertForbidden();
});

test('the permission grant is additive and repeatable', function (): void {
    seedRolesAndPermissions();
    $support = Role::query()->where('name', 'support')->firstOrFail();
    $support->givePermissionTo('faqs.view-any');
    $before = $support->permissions()->count();

    AdminContentPermissionsSeeder::grant();
    AdminContentPermissionsSeeder::grant();

    expect($support->permissions()->count())->toBe($before)
        ->and(userWithRole('content-manager')->can('careers.update'))->toBeTrue()
        ->and(userWithRole('content-manager')->can('talent.publish'))->toBeTrue()
        ->and(userWithRole('content-manager')->can('career-applications.view-any'))->toBeFalse()
        ->and(userWithRole('finance-officer')->can('faqs.view-any'))->toBeFalse();
});

/* ---- lists ---- */

test('every content list searches, filters and sorts', function (string $collection, Closure $make, array $filters, array $sorts): void {
    actingAsRole('super-admin');

    [$alpha, $zulu] = $make();
    $ids = fn (string $query): array => array_column((array) $this->getJson(CONTENT."/{$collection}?{$query}")->assertOk()->json('data'), 'id');

    expect($ids('q=Alphaword'))->toBe([$alpha->id]);

    foreach ($filters as $filter) {
        [$name, $value] = $filter($alpha);
        expect($ids("filter[{$name}]=".urlencode((string) $value)))->toBe([$alpha->id], "filter {$name}");
    }

    foreach ($sorts as $sort) {
        expect($ids("sort={$sort}"))->toBe([$alpha->id, $zulu->id], "sort {$sort}")
            ->and($ids("sort=-{$sort}"))->toBe([$zulu->id, $alpha->id], "sort -{$sort}");
    }

    expect($ids('per_page=1'))->toHaveCount(1);
})->with([
    'blog' => [
        'blog',
        fn (): array => [
            BlogPost::factory()->create(['title' => 'Alphaword', 'published_at' => now()->subDays(9), 'created_at' => now()->subDays(9), 'updated_at' => now()->subDays(9)]),
            BlogPost::factory()->draft()->create(['title' => 'Zulu', 'published_at' => now()->subDay()]),
        ],
        [fn ($a): array => ['status', 'published'], fn ($a): array => ['category_id', $a->category_id]],
        ['title', 'published_at', 'created_at', 'updated_at'],
    ],
    'stories' => [
        'stories',
        fn (): array => [
            Testimonial::factory()->create(['student_name' => 'Alphaword', 'sort_order' => 1, 'created_at' => now()->subDays(9), 'updated_at' => now()->subDays(9)]),
            Testimonial::factory()->unpublished()->create(['student_name' => 'Zulu', 'sort_order' => 2]),
        ],
        [fn ($a): array => ['status', 'published'], fn ($a): array => ['programme_id', $a->programme_id]],
        ['sort_order', 'student_name', 'created_at', 'updated_at'],
    ],
    'talent' => [
        'talent',
        fn (): array => [
            TalentProfile::factory()->create(['name' => 'Alphaword', 'sort_order' => 1, 'availability' => TalentAvailability::OpenToContract, 'created_at' => now()->subDays(9), 'updated_at' => now()->subDays(9)]),
            TalentProfile::factory()->unpublished()->withoutConsent()->create(['name' => 'Zulu', 'sort_order' => 2]),
        ],
        [
            fn ($a): array => ['status', 'published'],
            fn ($a): array => ['consent', 'true'],
            fn ($a): array => ['programme_id', $a->programme_id],
            fn ($a): array => ['availability', $a->availability->value],
        ],
        ['sort_order', 'name', 'created_at', 'updated_at'],
    ],
    'careers' => [
        'careers',
        fn (): array => [
            CareerRole::factory()->create(['title' => 'Alphaword', 'department' => 'Admin', 'employment_type' => 'Volunteer', 'sort_order' => 1, 'created_at' => now()->subDays(9), 'updated_at' => now()->subDays(9)]),
            CareerRole::factory()->closed()->create(['title' => 'Zulu', 'department' => 'Teaching', 'employment_type' => 'Full-time', 'sort_order' => 2]),
        ],
        [fn ($a): array => ['status', 'published'], fn ($a): array => ['department', 'Admin'], fn ($a): array => ['employment_type', 'Volunteer']],
        ['sort_order', 'title', 'department', 'created_at', 'updated_at'],
    ],
    'faqs' => [
        'faqs',
        fn (): array => [
            Faq::factory()->create(['question' => 'Alphaword?', 'sort_order' => 1, 'is_published' => true, 'created_at' => now()->subDays(9), 'updated_at' => now()->subDays(9)]),
            Faq::factory()->create(['question' => 'Zulu?', 'sort_order' => 2, 'is_published' => false]),
        ],
        [fn ($a): array => ['status', 'published']],
        ['sort_order', 'question', 'created_at', 'updated_at'],
    ],
    'videos' => [
        'videos',
        fn (): array => [
            Video::factory()->create(['title' => 'Alphaword', 'category' => 'Tour', 'status' => 'published', 'sort_order' => 1, 'created_at' => now()->subDays(9), 'updated_at' => now()->subDays(9)]),
            Video::factory()->create(['title' => 'Zulu', 'category' => 'Talks', 'sort_order' => 2]),
        ],
        [fn ($a): array => ['status', 'published'], fn ($a): array => ['category', 'Tour']],
        ['sort_order', 'title', 'created_at', 'updated_at'],
    ],
    'blog categories' => [
        'blog-categories',
        fn (): array => [
            BlogCategory::factory()->create(['name' => 'Alphaword', 'slug' => 'alphaword', 'sort_order' => 1, 'created_at' => now()->subDays(9)]),
            BlogCategory::factory()->create(['name' => 'Zulu', 'slug' => 'zulu', 'sort_order' => 2]),
        ],
        [],
        ['sort_order', 'name', 'created_at'],
    ],
    'video categories' => [
        'video-categories',
        fn (): array => [
            VideoCategory::factory()->create(['name' => 'Alphaword', 'sort_order' => 1, 'created_at' => now()->subDays(9)]),
            VideoCategory::factory()->create(['name' => 'Zulu', 'sort_order' => 2]),
        ],
        [],
        ['sort_order', 'name', 'created_at'],
    ],
]);
