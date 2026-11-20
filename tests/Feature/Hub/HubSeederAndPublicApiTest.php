<?php

declare(strict_types=1);

use App\Enums\HubPlan;
use App\Models\HubAmenity;
use App\Models\HubPlanConfig;
use App\Models\HubPrice;
use App\Models\HubSpace;
use Database\Seeders\HubSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        HubSeeder::class,
    ]);
});

test('hub seeder populates plans, spaces, placeholder kobo prices, and amenities idempotently', function (): void {
    expect(HubPlanConfig::query()->count())->toBe(4)
        ->and(HubSpace::query()->count())->toBe(3)
        ->and(HubPrice::query()->count())->toBe(11)
        ->and(HubAmenity::query()->count())->toBe(8);

    $training = HubSpace::query()->where('slug', 'training')->firstOrFail();
    $flexi = HubSpace::query()->where('slug', 'flexi')->firstOrFail();
    $meeting = HubSpace::query()->where('slug', 'meeting')->firstOrFail();

    expect(Str::isUuid($training->id))->toBeTrue()
        ->and($training->capacity)->toBe(28)
        ->and($training->price_per_seat)->toBeFalse()
        ->and($flexi->capacity)->toBe(12)
        ->and($flexi->price_per_seat)->toBeTrue()
        ->and($flexi->priceForPlan(HubPlan::Hourly))->toBeNull()
        ->and($meeting->capacity)->toBe(10)
        ->and($meeting->badge)->toBe('3-in-1 private space');

    $training->update(['tagline' => null, 'description' => 'Edited training room description']);
    $this->seed(HubSeeder::class);

    expect(HubSpace::query()->count())->toBe(3)
        ->and(HubPrice::query()->count())->toBe(11)
        ->and($training->fresh()?->description)->toBe('Edited training room description');
});

test('public hub overview endpoint returns address, closing time, plans, active spaces with prices, and amenities', function (): void {
    HubSpace::factory()->inactive()->create(['slug' => 'hidden-space']);

    $response = $this->getJson('/api/v1/hub');

    $response->assertOk()
        ->assertJsonPath('data.closing_time', '18:00')
        ->assertJsonPath('data.currency', 'NGN')
        ->assertJsonCount(4, 'data.plans')
        ->assertJsonCount(3, 'data.spaces')
        ->assertJsonCount(8, 'data.amenities')
        ->assertJsonPath('data.spaces.0.slug', 'training')
        ->assertJsonPath('data.spaces.1.slug', 'flexi')
        ->assertJsonPath('data.spaces.1.price_per_seat', true)
        ->assertJsonPath('data.spaces.2.slug', 'meeting');

    expect($response->json('data.address'))->toContain('Awka Trade Centre Complex')
        ->and(collect($response->json('data.spaces'))->pluck('slug')->all())->toBe(['training', 'flexi', 'meeting']);
});

test('public hub spaces list and detail endpoints return active spaces and 404 for unknown or inactive slugs', function (): void {
    HubSpace::factory()->inactive()->create(['slug' => 'archived-room']);

    $this->getJson('/api/v1/hub/spaces')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.slug', 'training')
        ->assertJsonPath('data.0.prices.0.plan', 'hourly')
        ->assertJsonPath('data.0.prices.0.price_kobo', 1_000_000)
        ->assertJsonPath('data.0.prices.0.price', 'NGN 10,000');

    $this->getJson('/api/v1/hub/spaces/flexi')
        ->assertOk()
        ->assertJsonPath('data.slug', 'flexi')
        ->assertJsonPath('data.capacity', 12)
        ->assertJsonPath('data.price_per_seat', true)
        ->assertJsonCount(3, 'data.prices');

    $this->getJson('/api/v1/hub/spaces/archived-room')
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->getJson('/api/v1/hub/spaces/does-not-exist')
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND');
});
