<?php

declare(strict_types=1);

use App\Enums\ProgrammeStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\LevelModule;
use App\Models\MediaAsset;
use App\Models\Programme;
use App\Models\ProgrammeCategory;
use App\Models\ProgrammeLevel;

const PROGRAMMES = '/api/v1/admin/programmes';

/**
 * @return array<string, mixed>
 */
function curriculum(string ...$modules): array
{
    return ['levels' => [[
        'kind' => 'Beginner',
        'modules' => array_map(static fn (string $name): array => ['name' => $name], $modules),
    ]]];
}

test('a new programme is a draft, hidden from the public until published', function (): void {
    $actor = actingAsRole('content-manager');
    $category = ProgrammeCategory::factory()->create();

    $response = $this->postJson(PROGRAMMES, [
        'name' => 'Cloud Basics', 'category_id' => $category->id, 'tagline' => 'Start in the cloud',
    ])->assertCreated()
        ->assertJsonPath('data.slug', 'cloud-basics')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.version', 1);

    $id = $response->json('data.id');
    $this->getJson('/api/v1/programmes/cloud-basics')->assertNotFound();

    $this->putJson(PROGRAMMES."/{$id}/status", ['status' => 'published'])->assertOk()->assertJsonPath('data.status', 'published');

    $this->getJson('/api/v1/programmes/cloud-basics')->assertOk();
    expect(Programme::query()->findOrFail($id)->is_published)->toBeTrue()
        ->and(auditCount('programme.created', $actor->id))->toBe(1)
        ->and(auditCount('programme.status_changed', $actor->id))->toBe(1);

    $this->putJson(PROGRAMMES."/{$id}/status", ['status' => 'published'])->assertOk();
    expect(auditCount('programme.status_changed'))->toBe(1);

    $this->putJson(PROGRAMMES."/{$id}/status", ['status' => 'archived'])->assertOk();
    $this->getJson('/api/v1/programmes/cloud-basics')->assertNotFound();
});

test('status and the legacy published flag stay in step when set from either side', function (): void {
    $published = Programme::factory()->create();
    $draft = Programme::factory()->unpublished()->create();

    expect($published->status)->toBe(ProgrammeStatus::Published)
        ->and($draft->status)->toBe(ProgrammeStatus::Draft);

    $published->update(['is_published' => false]);
    $draft->update(['status' => ProgrammeStatus::Published]);

    expect($published->refresh()->status)->toBe(ProgrammeStatus::Draft)
        ->and($draft->refresh()->is_published)->toBeTrue()
        ->and($draft->published_at)->not->toBeNull();
});

test('updating a programme validates input and locks the slug once published', function (): void {
    actingAsRole('content-manager');
    $programme = Programme::factory()->create();

    $this->patchJson(PROGRAMMES."/{$programme->id}", ['name' => '', 'category_id' => 'nope'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'category_id']);
    $this->patchJson(PROGRAMMES."/{$programme->id}", ['slug' => 'new-slug'])
        ->assertUnprocessable()->assertJsonValidationErrors(['slug']);
    $this->patchJson(PROGRAMMES."/{$programme->id}", ['name' => 'Renamed', 'is_kids' => true])
        ->assertOk()->assertJsonPath('data.name', 'Renamed')->assertJsonPath('data.is_kids', true);

    expect(auditCount('programme.updated'))->toBe(1);
});

test('publishing a new version increments it and keeps the earlier content', function (): void {
    $actor = actingAsRole('content-manager');
    $programme = Programme::factory()->create(['name' => 'Original']);
    $url = PROGRAMMES."/{$programme->id}";

    $this->patchJson($url, ['name' => 'Edited'])->assertOk()->assertJsonPath('data.version', 1);
    $this->postJson("{$url}/publish-version")->assertOk()->assertJsonPath('data.version', 2);

    $versions = $this->getJson("{$url}/versions")->assertOk();
    expect($versions->json('data.*.version'))->toBe([2, 1])
        ->and($versions->json('data.0.content.name'))->toBe('Edited')
        ->and($versions->json('data.1.content.name'))->toBe('Original')
        ->and(auditCount('programme.version_published', $actor->id))->toBe(1);

    $this->getJson("{$url}/versions/{$versions->json('data.1.id')}")->assertOk()->assertJsonPath('data.version', 1);

    $other = Programme::factory()->create();
    $this->getJson(PROGRAMMES."/{$other->id}/versions/{$versions->json('data.1.id')}")->assertNotFound();
});

test('a running cohort stays pinned to the programme version it started on', function (): void {
    actingAsRole('super-admin');
    $programme = Programme::factory()->create();
    $first = Cohort::factory()->create(['programme_id' => $programme->id]);
    $second = Cohort::factory()->create(['programme_id' => $programme->id]);

    $this->postJson("/api/v1/admin/cohorts/{$first->id}/start")->assertOk()->assertJsonPath('data.programme_version', 1);
    $this->postJson(PROGRAMMES."/{$programme->id}/publish-version")->assertOk()->assertJsonPath('data.version', 2);
    $this->postJson("/api/v1/admin/cohorts/{$second->id}/start")->assertOk()->assertJsonPath('data.programme_version', 2);

    $this->postJson("/api/v1/admin/cohorts/{$first->id}/start")->assertOk()->assertJsonPath('data.programme_version', 1);
    expect($first->refresh()->programme_version)->toBe(1);
});

test('the curriculum is synced and modules can be reordered per level', function (): void {
    actingAsRole('content-manager');
    $programme = Programme::factory()->create();
    $url = PROGRAMMES."/{$programme->id}";

    $response = $this->putJson("{$url}/curriculum", curriculum('One', 'Two', 'Three'))->assertOk();
    $levelId = $response->json('data.levels.0.id');
    $ids = $response->json('data.levels.0.modules.*.id');

    $reversed = array_reverse($ids);
    $this->putJson("{$url}/levels/{$levelId}/modules/order", ['module_ids' => $reversed])
        ->assertOk()->assertJsonPath('data.levels.0.modules.0.name', 'Three');
    $this->putJson("{$url}/levels/{$levelId}/modules/order", ['module_ids' => $reversed])->assertOk();
    $this->putJson("{$url}/levels/{$levelId}/modules/order", ['module_ids' => [$ids[0]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['module_ids']);

    // Keep one module (renamed), drop the rest.
    $this->putJson("{$url}/curriculum", ['levels' => [[
        'kind' => 'Beginner', 'modules' => [['id' => $ids[0], 'name' => 'Only']],
    ]]])->assertOk();

    expect(LevelModule::query()->pluck('name')->all())->toBe(['Only'])
        ->and(auditCount('programme.curriculum_updated'))->toBe(2)
        ->and(auditCount('programme.modules_reordered'))->toBe(1);

    $foreign = LevelModule::factory()->create();
    $this->putJson("{$url}/curriculum", ['levels' => [[
        'kind' => 'Beginner', 'modules' => [['id' => $foreign->id, 'name' => 'Stolen']],
    ]]])->assertUnprocessable()->assertJsonValidationErrors(['levels.0.modules.0.id']);

    $otherLevel = ProgrammeLevel::factory()->create();
    $this->putJson("{$url}/levels/{$otherLevel->id}/modules/order", ['module_ids' => [$foreign->id]])->assertNotFound();
});

test('certifications, tags and tools are replaced and reach the public page', function (): void {
    actingAsRole('content-manager');
    $programme = Programme::factory()->create();
    $url = PROGRAMMES."/{$programme->id}";
    $public = "/api/v1/programmes/{$programme->slug}";

    $this->getJson($public)->assertOk();

    $this->putJson("{$url}/certifications", ['certifications' => ['AWS CP', 'Azure Fundamentals']])
        ->assertOk()->assertJsonPath('data.certifications', ['AWS CP', 'Azure Fundamentals']);
    $this->putJson("{$url}/tags", ['tags' => ['Cloud']])->assertOk()->assertJsonPath('data.tags', ['Cloud']);
    $this->putJson("{$url}/tools", ['tools_text' => 'Terraform'])->assertOk()->assertJsonPath('data.tools_text', 'Terraform');

    // The public cache was invalidated.
    $this->getJson($public)->assertOk()
        ->assertJsonPath('data.tools_text', 'Terraform')
        ->assertJsonPath('data.certifications.0.name', 'AWS CP');

    expect(auditCount('programme.certifications_updated'))->toBe(1)
        ->and(auditCount('programme.updated'))->toBe(2);
});

test('website settings take naira, store kobo and require a PDF syllabus', function (): void {
    actingAsRole('content-manager');
    $programme = Programme::factory()->create();
    $pdf = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/s.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10]);
    $image = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/i.png', 'mime_type' => 'image/png', 'size_bytes' => 10]);
    $url = PROGRAMMES."/{$programme->id}/website";

    $this->putJson($url, ['price_override' => '10.999', 'syllabus_file_id' => $image->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['price_override', 'syllabus_file_id']);

    $this->putJson($url, [
        'price_override' => '175000.50', 'show_price' => false, 'is_featured' => true, 'syllabus_file_id' => $pdf->id,
    ])->assertOk()
        ->assertJsonPath('data.website.price_override_kobo', 17500050)
        ->assertJsonPath('data.website.price_override', '175000.50')
        ->assertJsonPath('data.website.show_price', false)
        ->assertJsonPath('data.website.syllabus_file_id', $pdf->id);

    expect(auditCount('programme.website_updated'))->toBe(1);

    // The live public contract is unchanged by the override (payments do not charge it yet).
    $this->getJson("/api/v1/programmes/{$programme->slug}")->assertOk()->assertJsonPath('data.fee_kobo', 15000000);

    actingAsRole('super-admin');
    $this->deleteJson("/api/v1/admin/files/{$pdf->id}")->assertConflict();
});

test('preview shows unsaved edits without writing anything', function (): void {
    actingAsRole('content-manager');
    $programme = Programme::factory()->create(['name' => 'Saved name']);

    $this->postJson(PROGRAMMES."/{$programme->id}/preview", [
        'name' => 'Unsaved name',
        'show_price' => false,
        'certifications' => ['Not saved yet'],
        ...curriculum('Preview module'),
    ])->assertOk()
        ->assertJsonPath('data.name', 'Unsaved name')
        ->assertJsonPath('data.fee_kobo', null)
        ->assertJsonPath('data.certifications.0.name', 'Not saved yet')
        ->assertJsonPath('data.levels.0.modules.0.name', 'Preview module');

    expect($programme->refresh()->name)->toBe('Saved name')
        ->and(LevelModule::query()->count())->toBe(0)
        ->and($programme->certifications()->count())->toBe(0);
});

test('only unused programmes can be deleted', function (): void {
    actingAsRole('content-manager');
    $withCohort = Cohort::factory()->create()->programme;
    $withApplication = Application::factory()->create()->programme;
    $unused = Programme::factory()->create();

    $this->deleteJson(PROGRAMMES."/{$withCohort->id}")->assertConflict();
    $this->deleteJson(PROGRAMMES."/{$withApplication->id}")->assertConflict();
    $this->deleteJson(PROGRAMMES."/{$unused->id}")->assertNoContent();

    expect(Programme::query()->find($unused->id))->toBeNull()
        ->and(auditCount('programme.deleted'))->toBe(1);
});

test('programme permissions follow the roles', function (): void {
    $programme = Programme::factory()->create();

    actingAsRole('finance-officer');
    $this->getJson(PROGRAMMES)->assertForbidden();

    actingAsRole('admissions-officer');
    $this->getJson(PROGRAMMES)->assertOk();
    $this->patchJson(PROGRAMMES."/{$programme->id}", ['name' => 'No'])->assertForbidden();
    $this->putJson(PROGRAMMES."/{$programme->id}/status", ['status' => 'draft'])->assertForbidden();
});

test('the programme list supports search, every filter and every sort', function (): void {
    actingAsRole('super-admin');
    $category = ProgrammeCategory::factory()->create();
    $alpha = Programme::factory()->create(['name' => 'Alpha', 'slug' => 'alpha', 'sort_order' => 2, 'category_id' => $category->id, 'is_featured' => true]);
    $bravo = Programme::factory()->unpublished()->create(['name' => 'Bravo', 'slug' => 'bravo', 'sort_order' => 1, 'is_kids' => true]);
    $bravo->update(['version' => 3]);
    Programme::query()->whereKey($alpha->id)->update(['created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);

    $names = fn (string $query): array => $this->getJson(PROGRAMMES."?{$query}")->assertOk()->json('data.*.name');

    expect($names('q=brav'))->toBe(['Bravo'])
        ->and($names('filter[status]=draft'))->toBe(['Bravo'])
        ->and($names("filter[category_id]={$category->id}"))->toBe(['Alpha'])
        ->and($names('filter[is_featured]=true'))->toBe(['Alpha'])
        ->and($names('filter[is_kids]=true'))->toBe(['Bravo'])
        ->and($names(''))->toBe(['Bravo', 'Alpha']);

    foreach (['name' => 'Alpha', 'sort_order' => 'Bravo', 'status' => 'Bravo', 'version' => 'Alpha', 'created_at' => 'Alpha', 'updated_at' => 'Alpha'] as $sort => $first) {
        expect($names("sort={$sort}")[0])->toBe($first, "sort={$sort}")
            ->and($names("sort=-{$sort}")[0])->not->toBe($first, "sort=-{$sort}");
    }
});

test('category, certification and version lists support search, filters and sorts', function (): void {
    actingAsRole('super-admin');
    ProgrammeCategory::factory()->create(['name' => 'Aaa', 'slug' => 'aaa', 'sort_order' => 2]);
    ProgrammeCategory::factory()->create(['name' => 'Zzz', 'slug' => 'zzz', 'sort_order' => 1]);
    $programme = Programme::factory()->create();
    $this->putJson(PROGRAMMES."/{$programme->id}/certifications", ['certifications' => ['Kubernetes', 'Linux']])->assertOk();
    $this->postJson(PROGRAMMES."/{$programme->id}/publish-version")->assertOk();

    $get = fn (string $url, string $field = 'name'): array => $this->getJson("/api/v1/admin/{$url}")->assertOk()->json("data.*.{$field}");

    expect($get('programme-categories?q=zz'))->toBe(['Zzz'])
        ->and($get('programme-categories?filter[slug]=aaa'))->toBe(['Aaa'])
        ->and($get('programme-categories?sort=name')[0])->toBe('Aaa')
        ->and($get('programme-categories?sort=-sort_order')[0])->not->toBe('Zzz')
        ->and($get('certifications?q=lin'))->toBe(['Linux'])
        ->and($get('certifications?filter[name]=Kubernetes'))->toBe(['Kubernetes'])
        ->and($get('certifications?sort=-name'))->toBe(['Linux', 'Kubernetes'])
        ->and($get('certifications?sort=created_at'))->toHaveCount(2)
        ->and($get("programmes/{$programme->id}/versions?q=Kubernetes", 'version'))->toContain(2)
        ->and($get("programmes/{$programme->id}/versions?filter[version]=1", 'version'))->toBe([1])
        ->and($get("programmes/{$programme->id}/versions?sort=version", 'version'))->toBe([1, 2])
        ->and($get("programmes/{$programme->id}/versions?sort=-created_at", 'version'))->toHaveCount(2);
});
