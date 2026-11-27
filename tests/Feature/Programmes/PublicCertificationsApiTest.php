<?php

declare(strict_types=1);

use App\Models\Certification;
use App\Models\Programme;
use App\Models\ProgrammeCategory;

beforeEach(function (): void {
    $this->software = ProgrammeCategory::factory()->create(['slug' => 'software']);
    $this->data = ProgrammeCategory::factory()->create(['slug' => 'data']);

    $this->web = Programme::factory()->create([
        'name' => 'Web', 'slug' => 'web', 'category_id' => $this->software->id,
        'is_published' => true, 'sort_order' => 1,
    ]);
    $this->analytics = Programme::factory()->create([
        'name' => 'Analytics', 'slug' => 'analytics', 'category_id' => $this->data->id,
        'is_published' => true, 'sort_order' => 2,
    ]);
    $draft = Programme::factory()->create(['category_id' => $this->data->id, 'is_published' => false]);

    $this->aws = Certification::factory()->create(['name' => 'AWS Cloud']);
    $this->azure = Certification::factory()->create(['name' => 'Azure Data']);
    $hidden = Certification::factory()->create(['name' => 'Draft Only']);
    Certification::factory()->create(['name' => 'Unused']);

    $this->web->certifications()->attach($this->aws);
    $this->analytics->certifications()->attach([$this->aws->id, $this->azure->id]);
    $draft->certifications()->attach([$this->azure->id, $hidden->id]);
});

test('lists only certifications of published programmes with the important fields', function (): void {
    $this->getJson('/api/v1/certifications')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertExactJsonStructure([
            'data' => ['*' => ['id', 'name', 'programmes' => ['*' => ['name', 'slug']]]],
            'links', 'meta',
        ])
        ->assertJsonPath('data.0.name', 'AWS Cloud')
        ->assertJsonPath('data.0.programmes.0.slug', 'web')
        ->assertJsonPath('data.0.programmes.1.slug', 'analytics')
        ->assertJsonPath('data.1.name', 'Azure Data')
        ->assertJsonCount(1, 'data.1.programmes');
});

test('filters by name, category and programme', function (): void {
    $this->getJson('/api/v1/certifications?q=azure')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Azure Data');

    $this->getJson('/api/v1/certifications?q=%25')->assertOk()->assertJsonCount(0, 'data');

    $this->getJson('/api/v1/certifications?category=software')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonCount(1, 'data.0.programmes')
        ->assertJsonPath('data.0.programmes.0.slug', 'web');

    $this->getJson('/api/v1/certifications?programme=analytics')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonCount(1, 'data.0.programmes');
});

test('paginates and rejects out of range page sizes', function (): void {
    $this->getJson('/api/v1/certifications?per_page=1&page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Azure Data')
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/v1/certifications?per_page=101')->assertUnprocessable();
});

test('cached results are refreshed when a certification is renamed', function (): void {
    $this->getJson('/api/v1/certifications')->assertJsonPath('data.0.name', 'AWS Cloud');

    $this->aws->update(['name' => 'AWS Practitioner']);

    $this->getJson('/api/v1/certifications')->assertJsonPath('data.0.name', 'AWS Practitioner');
});
