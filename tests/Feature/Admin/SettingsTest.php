<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\MediaAsset;
use App\Models\Setting;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Storage;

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
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('uploads/x/logo.png', 'png');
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
    $this->putJson('/api/v1/admin/settings', ['profile' => ['currency' => 'dollars']])->assertUnprocessable()->assertJsonValidationErrors(['profile.currency']);
    $this->putJson('/api/v1/admin/settings', ['profile' => ['name' => '']])->assertUnprocessable()->assertJsonValidationErrors(['profile.name']);
    $this->putJson('/api/v1/admin/settings', ['features' => ['hub' => 'maybe']])->assertUnprocessable()->assertJsonValidationErrors(['features.hub']);
    $this->putJson('/api/v1/admin/settings', ['branding' => ['logo_media_id' => fake()->uuid()]])->assertUnprocessable()->assertJsonValidationErrors(['branding.logo_media_id']);
    $this->putJson('/api/v1/admin/settings', ['profile' => ['course_fee_kobo' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['profile.course_fee_kobo']);
    $this->putJson('/api/v1/admin/settings', ['secrets' => ['x' => 1]])->assertUnprocessable();
    $this->putJson('/api/v1/admin/settings', [])->assertUnprocessable()->assertJsonValidationErrors(['settings']);

    expect(Setting::query()->where('key', 'like', 'profile.%')->count())->toBe(0);
});

test('only profile, branding and features are added to the live public settings endpoint', function (): void {
    $this->seed(SettingSeeder::class);

    $before = $this->getJson('/api/v1/settings/public')->assertOk()->json();

    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/settings', ['profile' => ['name' => 'Changed'], 'features' => ['hub' => false]])->assertOk();

    $after = $this->getJson('/api/v1/settings/public')->assertOk()->json();

    expect($after['data']['features']['hub'])->toBeFalse()
        ->and($after['data']['profile']['name'])->toBe('Changed');
    unset($before['data']['features'], $after['data']['features'], $before['data']['profile'], $after['data']['profile']);
    expect($after)->toBe($before);
});

test('public settings return the academy profile and branding with a public logo url', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('uploads/x/logo.png', 'png');
    Storage::disk('local')->put('uploads/x/new.png', 'png');
    $logo = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/x/logo.png', 'mime_type' => 'image/png', 'size_bytes' => 3]);
    $next = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/x/new.png', 'mime_type' => 'image/png', 'size_bytes' => 3]);

    $this->getJson('/api/v1/settings/public')->assertOk()
        ->assertJsonPath('data.profile.name', 'TFN Academy')
        ->assertJsonPath('data.profile.timezone', 'Africa/Lagos')
        ->assertJsonPath('data.branding.logo_url', null)
        ->assertJsonPath('data.branding.primary_color', null);

    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/settings', ['branding' => ['logo_media_id' => $logo->id, 'secondary_color' => '#F5A623']])->assertOk();

    Storage::disk('public')->assertExists('branding/logo.png');
    $this->getJson('/api/v1/settings/public')->assertOk()
        ->assertJsonPath('data.branding.logo_url', Storage::disk('public')->url('branding/logo.png'))
        ->assertJsonPath('data.branding.secondary_color', '#F5A623')
        ->assertJsonMissingPath('data.branding.logo_media_id');

    $this->deleteJson("/api/v1/admin/files/{$logo->id}")->assertConflict();

    $this->putJson('/api/v1/admin/settings', ['branding' => ['logo_media_id' => $next->id]])->assertOk();
    Storage::disk('public')->assertMissing('branding/logo.png');
    Storage::disk('public')->assertExists('branding/new.png');

    $this->putJson('/api/v1/admin/settings', ['branding' => ['logo_media_id' => null]])->assertOk();
    Storage::disk('public')->assertMissing('branding/new.png');
    $this->getJson('/api/v1/settings/public')->assertJsonPath('data.branding.logo_url', null);
});

test('the logo must be an image', function (): void {
    actingAsRole('super-admin');
    $pdf = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/x/a.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 3]);

    $this->putJson('/api/v1/admin/settings', ['branding' => ['logo_media_id' => $pdf->id]])
        ->assertUnprocessable()->assertJsonValidationErrors(['branding.logo_media_id']);
});

test('existing finance settings are not editable through the admin settings endpoint', function (): void {
    $this->seed(SettingSeeder::class);
    actingAsRole('super-admin');

    $before = Setting::query()->where('key', 'course_fee_kobo')->value('value');

    $this->putJson('/api/v1/admin/settings', ['course_fee_kobo' => 1])->assertUnprocessable();

    expect(Setting::query()->where('key', 'course_fee_kobo')->value('value'))->toBe($before);
});

test('the standard fee is read and changed in naira, with validation and audit', function (): void {
    $admin = actingAsRole('super-admin');
    $url = '/api/v1/admin/standard-fee';

    $this->getJson($url)->assertOk()->assertJsonPath('data.fee_kobo', 15_000_000)->assertJsonPath('data.fee', '150000.00');

    foreach ([[], ['fee' => 0], ['fee' => '-5'], ['fee' => '10.005'], ['fee' => 'abc']] as $bad) {
        $this->putJson($url, $bad)->assertJsonValidationErrors(['fee']);
    }

    $this->putJson($url, ['fee' => '175000.50'])->assertOk()->assertJsonPath('data.fee_kobo', 17_500_050);
    $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.course_fee_kobo', 17_500_050);
    expect(auditCount('settings.standard_fee_updated', $admin->id))->toBe(1);
});

test('only settings.update may change the standard fee', function (): void {
    actingAsRole('admin');

    $this->getJson('/api/v1/admin/standard-fee')->assertOk();
    $this->putJson('/api/v1/admin/standard-fee', ['fee' => '1000'])->assertForbidden();
});
