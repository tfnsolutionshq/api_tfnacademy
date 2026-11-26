<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\MediaAsset;
use App\Models\Setting;
use Database\Seeders\SettingSeeder;

test('settings return registry defaults grouped by profile, branding and features', function (): void {
    actingAsRole('super-admin');

    $this->getJson('/api/v1/admin/settings')
        ->assertOk()
        ->assertJsonPath('data.profile.name', 'TFN Academy')
        ->assertJsonPath('data.profile.currency', 'NGN')
        ->assertJsonPath('data.profile.timezone', 'Africa/Lagos')
        ->assertJsonPath('data.branding.primary_color', null)
        ->assertJsonPath('data.features.hub', true)
        ->assertJsonPath('data.features.corporate', true)
        ->assertJsonPath('data.features.kids', true)
        ->assertJsonPath('data.features.talent', true)
        ->assertJsonPath('data.features.careers', true);
});

test('settings permissions: view needs settings.view, update needs settings.update', function (): void {
    $this->getJson('/api/v1/admin/settings')->assertUnauthorized();

    actingAsRole('support');
    $this->getJson('/api/v1/admin/settings')->assertForbidden();

    // admin holds settings.view but not settings.update
    actingAsRole('admin');
    $this->getJson('/api/v1/admin/settings')->assertOk();
    $this->putJson('/api/v1/admin/settings', ['profile' => ['name' => 'X']])->assertForbidden();

    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/settings', ['profile' => ['name' => 'X Academy']])->assertOk();
});

test('updating settings persists typed values, is partial, and audits before and after', function (): void {
    $actor = actingAsRole('super-admin');
    $logo = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/x/logo.png', 'mime_type' => 'image/png', 'size_bytes' => 10]);

    $this->putJson('/api/v1/admin/settings', [
        'profile' => ['name' => 'TFN Academy Awka', 'domain' => 'tfnacademy.ng'],
        'branding' => ['primary_color' => '#1A2B3C', 'logo_media_id' => $logo->id],
        'features' => ['hub' => false],
    ])->assertOk()
        ->assertJsonPath('data.profile.name', 'TFN Academy Awka')
        ->assertJsonPath('data.profile.domain', 'tfnacademy.ng')
        ->assertJsonPath('data.branding.primary_color', '#1A2B3C')
        ->assertJsonPath('data.branding.logo_media_id', $logo->id)
        ->assertJsonPath('data.features.hub', false)
        ->assertJsonPath('data.features.kids', true);

    expect(Setting::query()->where('key', 'features.hub')->value('value'))->toBe('false')
        ->and(Setting::query()->where('key', 'features.hub')->value('is_public'))->toBeFalsy();

    $log = AuditLog::query()->where('action', 'settings.updated')->where('actor_id', $actor->id)->firstOrFail();
    expect($log->metadata['changes']['features.hub'])->toEqual(['from' => true, 'to' => false])
        ->and($log->metadata['changes']['profile.name']['from'])->toBe('TFN Academy');

    // Unchanged values do not create another audit row.
    $this->putJson('/api/v1/admin/settings', ['features' => ['hub' => false]])->assertOk();
    expect(auditCount('settings.updated', $actor->id))->toBe(1);

    // Partial update leaves the rest alone.
    $this->putJson('/api/v1/admin/settings', ['profile' => ['name' => 'Renamed']])->assertOk()
        ->assertJsonPath('data.branding.primary_color', '#1A2B3C');
});

test('settings validation rejects bad values, unknown keys and empty payloads', function (): void {
    actingAsRole('super-admin');

    $this->putJson('/api/v1/admin/settings', ['branding' => ['primary_color' => 'blue']])->assertUnprocessable()->assertJsonValidationErrors(['branding.primary_color']);
    $this->putJson('/api/v1/admin/settings', ['profile' => ['timezone' => 'Mars/Olympus']])->assertUnprocessable()->assertJsonValidationErrors(['profile.timezone']);
    $this->putJson('/api/v1/admin/settings', ['profile' => ['currency' => 'USD']])->assertUnprocessable()->assertJsonValidationErrors(['profile.currency']);
    $this->putJson('/api/v1/admin/settings', ['profile' => ['name' => '']])->assertUnprocessable()->assertJsonValidationErrors(['profile.name']);
    $this->putJson('/api/v1/admin/settings', ['features' => ['hub' => 'maybe']])->assertUnprocessable()->assertJsonValidationErrors(['features.hub']);
    $this->putJson('/api/v1/admin/settings', ['branding' => ['logo_media_id' => fake()->uuid()]])->assertUnprocessable()->assertJsonValidationErrors(['branding.logo_media_id']);
    $this->putJson('/api/v1/admin/settings', ['profile' => ['course_fee_kobo' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['profile.course_fee_kobo']);
    $this->putJson('/api/v1/admin/settings', ['secrets' => ['x' => 1]])->assertUnprocessable();
    $this->putJson('/api/v1/admin/settings', [])->assertUnprocessable()->assertJsonValidationErrors(['settings']);

    expect(Setting::query()->where('key', 'like', 'profile.%')->count())->toBe(0);
});

test('new settings never leak into the live public settings endpoint', function (): void {
    $this->seed(SettingSeeder::class);

    $before = $this->getJson('/api/v1/settings/public')->assertOk()->json();

    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/settings', ['profile' => ['name' => 'Changed'], 'features' => ['hub' => false]])->assertOk();

    $after = $this->getJson('/api/v1/settings/public')->assertOk()->json();

    // Only the feature flags are published (so the website can hide what is off).
    expect($after['data']['features']['hub'])->toBeFalse();
    unset($before['data']['features'], $after['data']['features']);
    expect($after)->toBe($before);
});

test('existing finance settings are not editable through the admin settings endpoint', function (): void {
    $this->seed(SettingSeeder::class);
    actingAsRole('super-admin');

    $before = Setting::query()->where('key', 'course_fee_kobo')->value('value');

    $this->putJson('/api/v1/admin/settings', ['course_fee_kobo' => 1])->assertUnprocessable();

    expect(Setting::query()->where('key', 'course_fee_kobo')->value('value'))->toBe($before);
});
