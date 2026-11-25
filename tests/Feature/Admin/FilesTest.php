<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\MediaAsset;
use App\Models\SiteSlot;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

function storedAsset(string $name = 'doc.pdf', string $mime = 'application/pdf', string $content = '%PDF-1.4 test'): MediaAsset
{
    $path = 'uploads/test/'.fake()->uuid().'.'.pathinfo($name, PATHINFO_EXTENSION);
    Storage::disk('local')->put($path, $content);

    return MediaAsset::query()->create([
        'disk' => 'local', 'path' => $path, 'original_name' => $name, 'mime_type' => $mime,
        'size_bytes' => strlen($content), 'collection' => 'test',
    ]);
}

test('an image upload is stored privately under a uuid name, re-encoded, recorded and audited', function (): void {
    $actor = actingAsRole('content-manager');

    $response = $this->postJson('/api/v1/admin/files', [
        'file' => UploadedFile::fake()->image('My Holiday Photo.jpg', 800, 600),
        'collection' => 'blog',
        'alt_text' => 'A photo',
    ])->assertCreated()
        ->assertJsonPath('data.kind', 'image')
        ->assertJsonPath('data.mime_type', 'image/jpeg')
        ->assertJsonPath('data.width', 800)
        ->assertJsonPath('data.height', 600)
        ->assertJsonPath('data.collection', 'blog');

    $media = MediaAsset::query()->findOrFail($response->json('data.id'));

    expect($media->disk)->toBe('local')
        ->and($media->path)->toMatch('#^uploads/blog/\d{4}/\d{2}/[0-9a-f-]{36}\.jpg$#')
        ->and($media->path)->not->toContain('Holiday')
        ->and(Storage::disk('local')->exists($media->path))->toBeTrue()
        ->and(Storage::disk('public')->exists($media->path))->toBeFalse()
        ->and($media->uploaded_by)->toBe($actor->id)
        ->and(auditCount('file.uploaded', $actor->id))->toBe(1);
});

test('uploaded images are re-encoded so embedded EXIF metadata is stripped', function (): void {
    actingAsRole('content-manager');

    $image = imagecreatetruecolor(40, 30);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\0GPS-SECRET-LOCATION";
    $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

    expect(str_contains($withExif, 'GPS-SECRET-LOCATION'))->toBeTrue();

    $response = $this->postJson('/api/v1/admin/files', [
        'file' => UploadedFile::fake()->createWithContent('gps.jpg', $withExif),
    ])->assertCreated();

    $stored = Storage::disk('local')->get(MediaAsset::query()->findOrFail($response->json('data.id'))->path);

    expect(str_contains((string) $stored, 'GPS-SECRET-LOCATION'))->toBeFalse();
});

test('pdf uploads are accepted and disallowed or oversized files are rejected with friendly errors', function (): void {
    actingAsRole('content-manager');

    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('brochure.pdf', 200, 'application/pdf')])
        ->assertCreated()
        ->assertJsonPath('data.kind', 'pdf');

    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('shell.php', 1, 'application/x-php')])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    // A "jpg" whose content is not an image.
    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('fake.jpg', 10, 'image/jpeg')])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    // Per-kind limit (pdf 5 MB) and transport ceiling (video 100 MB).
    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('huge.mp4', 200_000, 'video/mp4')])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    $this->postJson('/api/v1/admin/files', [])->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), 'collection' => 'Bad Collection!'])
        ->assertUnprocessable()->assertJsonValidationErrors(['collection']);
});

test('video uploads honour the configurable limit', function (): void {
    actingAsRole('content-manager');
    config()->set('tfn.uploads.max_kb.video', 1024);

    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4')])->assertCreated()->assertJsonPath('data.kind', 'video');
    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('long.mp4', 2000, 'video/mp4')])->assertUnprocessable();
});

test('file endpoints are permission gated', function (): void {
    $this->getJson('/api/v1/admin/files')->assertUnauthorized();

    actingAsRole('support');
    $this->getJson('/api/v1/admin/files')->assertForbidden();
    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertForbidden();

    actingAsRole('instructor');
    $this->getJson('/api/v1/admin/files')->assertForbidden();
});

test('files list supports search, filters and sorting', function (): void {
    actingAsRole('super-admin');
    storedAsset('prospectus.pdf');
    storedAsset('hero.jpg', 'image/jpeg');
    storedAsset('intro.mp4', 'video/mp4');

    $this->getJson('/api/v1/admin/files')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/admin/files?q=hero')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/files?filter[kind]=image')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/files?filter[kind]=video')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/files?filter[collection]=test')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/admin/files?filter[kind]=zip')->assertUnprocessable();

    $names = $this->getJson('/api/v1/admin/files?sort=original_name')->assertOk()->json('data.*.original_name');
    $sorted = $names;
    sort($sorted);
    expect($names)->toBe($sorted);
});

test('a signed download url works without a token, is bound to its user and expires', function (): void {
    $user = actingAsRole('content-manager');
    $media = storedAsset();

    $url = (string) $this->getJson("/api/v1/admin/files/{$media->id}")->assertOk()->json('data.download_url');

    // No bearer token needed: the browser opens the link directly.
    app('auth')->forgetGuards();
    $this->get($url)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'application/pdf');

    // Tampering breaks the signature.
    $this->get($url.'&extra=1')->assertForbidden();
    $this->get(preg_replace('/u=[^&]+/', 'u='.fake()->uuid(), $url))->assertForbidden();

    // Expiry (10 minutes by default).
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
    $this->travelBack();

    // Revoking the user's access invalidates links already issued.
    $user->removeRole('content-manager');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->get($url)->assertForbidden();
});

test('signed downloads stop working for deactivated users and for missing files', function (): void {
    $user = actingAsRole('content-manager');
    $media = storedAsset();
    $url = (string) $this->getJson("/api/v1/admin/files/{$media->id}")->json('data.download_url');

    Storage::disk('local')->delete($media->path);
    $this->get($url)->assertNotFound();

    Storage::disk('local')->put($media->path, 'x');
    $user->forceFill(['is_active' => false])->save();
    $this->get($url)->assertForbidden();
});

test('deleting a file removes it from storage, soft-deletes the record and audits it', function (): void {
    $actor = actingAsRole('super-admin');
    $media = storedAsset();

    $this->deleteJson("/api/v1/admin/files/{$media->id}")->assertNoContent();

    expect(Storage::disk('local')->exists($media->path))->toBeFalse()
        ->and(MediaAsset::query()->whereKey($media->id)->exists())->toBeFalse()
        ->and(MediaAsset::withTrashed()->whereKey($media->id)->exists())->toBeTrue()
        ->and(auditCount('file.deleted', $actor->id))->toBe(1);

    $this->deleteJson('/api/v1/admin/files/'.fake()->uuid())->assertNotFound();
});

test('a file used by a site slot cannot be deleted (409)', function (): void {
    actingAsRole('super-admin');
    $media = storedAsset('hero.jpg', 'image/jpeg');
    SiteSlot::query()->create(['slot_key' => 'hero1', 'media_asset_id' => $media->id]);

    $this->deleteJson("/api/v1/admin/files/{$media->id}")->assertStatus(409)->assertJsonPath('code', 'CONFLICT');

    expect(Storage::disk('local')->exists($media->path))->toBeTrue();
});

test('file uploads leave no audit row behind when validation fails', function (): void {
    actingAsRole('content-manager');

    $this->postJson('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])->assertUnprocessable();

    expect(AuditLog::query()->where('action', 'file.uploaded')->count())->toBe(0)
        ->and(MediaAsset::query()->count())->toBe(0);
});
