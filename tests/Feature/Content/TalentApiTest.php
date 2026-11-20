<?php

declare(strict_types=1);

use App\Models\Programme;
use App\Models\TalentProfile;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\TalentProfileSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed([
        ProgrammeSeeder::class,
        TalentProfileSeeder::class,
    ]);
});

test('talent index is paginated, filters by programme slug, and returns photo_url without private data', function (): void {
    Storage::fake('public');

    $talent = TalentProfile::query()->where('code', 't1')->firstOrFail();
    $talent->update(['photo_path' => 'talent/chiamaka.jpg']);

    $response = $this->getJson('/api/v1/talent?per_page=5');

    $response->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.total', 12)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('data.0.code', 't1')
        ->assertJsonPath('data.0.photo_url', Storage::disk('public')->url('talent/chiamaka.jpg'))
        ->assertJsonPath('data.0.programme.slug', 'frontend');

    expect($response->json('data.0'))->not->toHaveKeys([
        'photo_path',
        'consent_given_at',
        'is_published',
        'deleted_at',
    ]);

    $this->getJson('/api/v1/talent?programme=cloud')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 't2');

    $this->getJson('/api/v1/talent?filter[programme]=data')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 't3');

    $this->getJson('/api/v1/talent?per_page=101')
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');
});

test('only consented and published talent profiles are visible on list and show endpoints', function (): void {
    $frontend = Programme::query()->where('slug', 'frontend')->firstOrFail();

    $unpublished = TalentProfile::factory()->unpublished()->create([
        'code' => 't90',
        'programme_id' => $frontend->id,
    ]);

    $withoutConsent = TalentProfile::factory()->withoutConsent()->create([
        'code' => 't91',
        'programme_id' => $frontend->id,
        'is_published' => true,
    ]);

    $listResponse = $this->getJson('/api/v1/talent?per_page=50')->assertOk();
    $codes = collect($listResponse->json('data'))->pluck('code')->all();

    expect($codes)->toHaveCount(12)
        ->not->toContain($unpublished->code)
        ->not->toContain($withoutConsent->code);

    $this->getJson('/api/v1/talent/t1')
        ->assertOk()
        ->assertJsonPath('data.code', 't1')
        ->assertJsonPath('data.name', 'Chiamaka Obi');

    $this->getJson('/api/v1/talent/T1')
        ->assertOk()
        ->assertJsonPath('data.code', 't1');

    $this->getJson("/api/v1/talent/{$unpublished->code}")
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->getJson("/api/v1/talent/{$withoutConsent->code}")
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->getJson('/api/v1/talent/nonexistent')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');
});
