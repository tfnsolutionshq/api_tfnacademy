<?php

declare(strict_types=1);

use App\Models\Programme;
use App\Models\ProgrammeCategory;

const PROGRAMME_CATEGORIES = '/api/v1/admin/programme-categories';

test('a category is created with a generated slug, an empty icon and an end-of-list order', function (): void {
    $actor = actingAsRole('content-manager');
    ProgrammeCategory::factory()->create(['sort_order' => 7]);

    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'Cyber Security'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Cyber Security')
        ->assertJsonPath('data.slug', 'cyber-security')
        ->assertJsonPath('data.description', null)
        ->assertJsonPath('data.icon', null)
        ->assertJsonPath('data.sort_order', 8);

    expect(auditCount('programme.category_created', $actor->id))->toBe(1);
});

test('a category accepts every optional field on create', function (): void {
    actingAsRole('content-manager');

    $this->postJson(PROGRAMME_CATEGORIES, [
        'name' => 'Design', 'slug' => 'ui-ux', 'description' => 'Design programmes.', 'icon' => 'palette', 'sort_order' => 3,
    ])->assertCreated()
        ->assertJsonPath('data.slug', 'ui-ux')
        ->assertJsonPath('data.description', 'Design programmes.')
        ->assertJsonPath('data.icon', 'palette')
        ->assertJsonPath('data.sort_order', 3);

    $this->assertDatabaseHas('programme_categories', ['slug' => 'ui-ux', 'icon' => 'palette']);
});

test('names and slugs must be unique and slugs well formed', function (): void {
    actingAsRole('content-manager');
    ProgrammeCategory::factory()->create(['name' => 'Data', 'slug' => 'data']);
    $gone = ProgrammeCategory::factory()->create(['name' => 'Old', 'slug' => 'old']);
    $gone->delete();

    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'Data'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'Other', 'slug' => 'data'])->assertUnprocessable()->assertJsonValidationErrors(['slug']);
    // A deleted category still holds its slug (unique index).
    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'Old'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'Other', 'slug' => 'Bad Slug'])->assertUnprocessable()->assertJsonValidationErrors(['slug']);
    $this->postJson(PROGRAMME_CATEGORIES, [])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'X', 'sort_order' => -1])->assertUnprocessable()->assertJsonValidationErrors(['sort_order']);
});

test('a category can be updated, partially, and keeps its own name and slug', function (): void {
    $actor = actingAsRole('content-manager');
    $category = ProgrammeCategory::factory()->create(['name' => 'Data', 'slug' => 'data', 'icon' => 'chart', 'sort_order' => 1]);
    $other = ProgrammeCategory::factory()->create(['slug' => 'taken']);

    $this->patchJson(PROGRAMME_CATEGORIES."/{$category->id}", ['name' => 'Data', 'description' => 'All things data.'])
        ->assertOk()
        ->assertJsonPath('data.description', 'All things data.')
        ->assertJsonPath('data.slug', 'data')
        ->assertJsonPath('data.icon', 'chart');

    $this->patchJson(PROGRAMME_CATEGORIES."/{$category->id}", ['sort_order' => 9, 'icon' => null, 'slug' => 'data-ai'])
        ->assertOk()
        ->assertJsonPath('data.sort_order', 9)
        ->assertJsonPath('data.icon', null)
        ->assertJsonPath('data.slug', 'data-ai')
        ->assertJsonPath('data.name', 'Data');

    $this->patchJson(PROGRAMME_CATEGORIES."/{$category->id}", ['slug' => $other->slug])->assertJsonValidationErrors(['slug']);
    $this->patchJson(PROGRAMME_CATEGORIES."/{$category->id}", ['name' => $other->name])->assertJsonValidationErrors(['name']);
    $this->patchJson(PROGRAMME_CATEGORIES.'/'.fake()->uuid(), ['name' => 'Nope'])->assertNotFound();

    expect(auditCount('programme.category_updated', $actor->id))->toBe(2);
});

test('a category in use cannot be deleted, an empty one can', function (): void {
    $actor = actingAsRole('content-manager');
    $category = ProgrammeCategory::factory()->create();
    $programme = Programme::factory()->create(['category_id' => $category->id]);

    $this->deleteJson(PROGRAMME_CATEGORIES."/{$category->id}")->assertConflict();

    // A deleted programme still counts: it would lose its category on restore.
    $programme->delete();
    $this->deleteJson(PROGRAMME_CATEGORIES."/{$category->id}")->assertConflict();
    $programme->forceDelete();

    $this->deleteJson(PROGRAMME_CATEGORIES."/{$category->id}")->assertNoContent();
    $this->assertSoftDeleted('programme_categories', ['id' => $category->id]);
    expect(auditCount('programme.category_deleted', $actor->id))->toBe(1);
});

test('the admin list shows the description and icon fields', function (): void {
    actingAsRole('super-admin');

    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'Robotics', 'description' => 'Build robots.'])->assertCreated();

    $this->getJson(PROGRAMME_CATEGORIES.'?q=robot')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'robotics')
        ->assertJsonPath('data.0.description', 'Build robots.')
        ->assertJsonPath('data.0.icon', null);
});

test('only holders of programme-categories.manage can change categories', function (): void {
    $category = ProgrammeCategory::factory()->create();

    foreach (['finance-officer', 'hub-manager', 'admissions-officer', 'instructor', 'student'] as $role) {
        actingAsRole($role);
        $this->postJson(PROGRAMME_CATEGORIES, ['name' => "Blocked {$role}"])->assertForbidden();
        $this->patchJson(PROGRAMME_CATEGORIES."/{$category->id}", ['name' => 'Blocked'])->assertForbidden();
        $this->deleteJson(PROGRAMME_CATEGORIES."/{$category->id}")->assertForbidden();
    }

    expect(ProgrammeCategory::query()->count())->toBe(1);
});

test('guests cannot change categories', function (): void {
    $this->postJson(PROGRAMME_CATEGORIES, ['name' => 'Nope'])->assertUnauthorized();
});

test('the permission is held by the programme managers and sits in the programmes area', function (): void {
    expect(config('admin-areas.programmes.write'))->toContain('programme-categories.manage');

    foreach (['admin', 'content-manager'] as $role) {
        actingAsRole($role);
        expect(auth()->user()->can('programme-categories.manage'))->toBeTrue();
    }
});
