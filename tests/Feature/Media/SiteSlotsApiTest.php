<?php

declare(strict_types=1);

use App\Models\MediaAsset;
use App\Models\SiteSlot;
use Database\Seeders\SiteSlotSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(SiteSlotSeeder::class);
});

test('site slot seeder populates expected slot keys with null assets idempotently', function (): void {
    $this->seed(SiteSlotSeeder::class);

    expect(SiteSlot::query()->count())->toBe(33)
        ->and(SiteSlot::query()->whereNotNull('media_asset_id')->count())->toBe(0);

    $hero = SiteSlot::query()->where('slot_key', 'hero1')->firstOrFail();
    $fullstack = SiteSlot::query()->where('slot_key', 'prog-fullstack')->firstOrFail();

    expect(Str::isUuid($hero->id))->toBeTrue()
        ->and(Str::isUuid($fullstack->id))->toBeTrue();
});

test('public site slots endpoint maps slot keys to public urls and returns null for unset or private assets', function (): void {
    $publicAsset = MediaAsset::factory()->create([
        'disk' => 'public',
        'path' => 'slots/hero-banner.jpg',
        'alt_text' => 'TFN Academy campus',
    ]);

    $privateAsset = MediaAsset::factory()->onPrivateDisk()->create([
        'path' => 'private/secret.jpg',
    ]);

    SiteSlot::query()->where('slot_key', 'hero1')->update([
        'media_asset_id' => $publicAsset->id,
        'alt_text' => 'Custom hero alt',
    ]);

    SiteSlot::query()->where('slot_key', 'about')->update([
        'media_asset_id' => $privateAsset->id,
    ]);

    $response = $this->getJson('/api/v1/site/slots');

    $response->assertOk()
        ->assertJsonPath('data.prog-fullstack', null)
        ->assertJsonPath('data.hub1', null)
        ->assertJsonPath('data.corp1', null)
        ->assertJsonPath('data.about', null)
        ->assertJsonPath('meta.alt_texts.hero1', 'Custom hero alt');

    expect((string) $response->json('data.hero1'))->toContain('/storage/slots/hero-banner.jpg');
});
