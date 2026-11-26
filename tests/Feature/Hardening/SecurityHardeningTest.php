<?php

declare(strict_types=1);

use App\Enums\DataExportStatus;
use App\Logging\RedactPersonalData;
use App\Models\DataExport;
use App\Models\IdempotencyKey;
use App\Models\MediaAsset;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Notifications\StudentInvitationNotification;
use App\Services\Storage\FileUploadService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/* ---- personal data ---- */

test('personal data and secrets are removed from log lines', function (string $line, string $forbidden): void {
    expect(RedactPersonalData::clean($line))->not->toContain($forbidden);
})->with([
    ['Mail to ada.obi+x@example.com failed', 'ada.obi'],
    ['GET /reset?email=ada%40example.com', 'ada%40'],
    ['Call 08031234567 now', '08031234567'],
    ['Phone +2348031234567', '8031234567'],
    ['https://site/password-reset/abcdef123456?x=1', 'abcdef123456'],
    ['url?signature=deadbeef&u=1', 'deadbeef'],
    ['Authorization: Bearer 12|abcDEF', 'abcDEF'],
    ['Key sk_live_abc123XYZ used', 'abc123XYZ'],
    ["SQLSTATE[23000]: Duplicate entry 'Ada Obi' for key 'users' (Connection: mysql, SQL: insert into users values (Ada Obi, 1999-01-01))", 'Ada Obi'],
]);

test('the configured log channel writes redacted messages, context and exceptions', function (): void {
    $path = storage_path('logs/redaction-test.log');
    @unlink($path);
    config(['logging.channels.single.path' => $path, 'logging.default' => 'single']);
    Log::forgetChannel('single');

    Log::error('Failed for ada@example.com', [
        'phone' => '08031234567',
        'user' => new User(['name' => 'Ada Obi']),
        'exception' => new RuntimeException('Bad value ada@example.com'),
    ]);

    $written = (string) file_get_contents($path);
    @unlink($path);

    expect($written)->toContain('[email]', '[phone]', 'RuntimeException')
        ->not->toContain('ada@example.com')
        ->not->toContain('08031234567')
        ->not->toContain('Ada Obi');
});

test('queued messages that carry sign-in tokens are stored encrypted', function (): void {
    config(['queue.default' => 'database']);
    $user = userWithRole('student');

    expect(new StaffInvitationNotification('x'))->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and(new StudentInvitationNotification('x'))->toBeInstanceOf(ShouldBeEncrypted::class);

    $user->notify(new StudentInvitationNotification('very-secret-token'));

    expect((string) DB::table('jobs')->value('payload'))->not->toContain('very-secret-token');
});

test('every queued job without its own rule is retried three times with a delay', function (): void {
    config(['queue.default' => 'database']);

    userWithRole('student')->notify(new StaffInvitationNotification('x'));

    $payload = (array) json_decode((string) DB::table('jobs')->value('payload'), true);

    expect($payload['maxTries'])->toBe(3)->and($payload['backoff'])->toBe('60,300');
});

test('old records and export files are pruned while recent ones and audit logs stay', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('exports/old.csv', 'x');
    $file = MediaAsset::query()->create(['disk' => 'local', 'path' => 'exports/old.csv', 'mime_type' => 'text/csv', 'size_bytes' => 1, 'collection' => DataExport::COLLECTION]);
    $file->forceFill(['created_at' => now()->subDays(8)])->save();
    $export = DataExport::query()->create(['type' => 'payments', 'status' => DataExportStatus::Completed, 'media_asset_id' => $file->id]);
    NotificationDelivery::factory()->create(['created_at' => now()->subDays(31)]);
    $recent = NotificationDelivery::factory()->create();
    IdempotencyKey::query()->create(['route' => 'r', 'key' => 'k', 'request_hash' => str_repeat('a', 64), 'response_status' => 201, 'response_body' => [], 'expires_at' => now()->subHour()]);
    $actor = userWithRole('admin');
    DB::table('audit_logs')->insert(['id' => (string) Str::uuid(), 'actor_id' => $actor->id, 'action' => 'x.y', 'created_at' => now()->subYears(2), 'updated_at' => now()->subYears(2)]);

    $this->artisan('data:prune')->assertSuccessful();

    Storage::disk('local')->assertMissing('exports/old.csv');
    expect(NotificationDelivery::query()->pluck('id')->all())->toBe([$recent->id])
        ->and(IdempotencyKey::query()->count())->toBe(0)
        ->and($export->fresh())->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'x.y')->exists())->toBeTrue();
});

/* ---- uploads and sign-up ---- */

test('uploads are limited to 20 a minute per person, and other requests do not count', function (): void {
    Storage::fake('local');
    actingAsRole('content-manager');
    $upload = fn () => $this->post('/api/v1/admin/files', ['file' => UploadedFile::fake()->image('a.jpg', 5, 5)], ['Accept' => 'application/json']);

    foreach (range(1, 20) as $i) {
        $upload()->assertCreated();
    }

    $upload()->assertStatus(429);
    $this->getJson('/api/v1/admin/files')->assertOk();

    expect(class_exists(FileUploadService::class))->toBeTrue();
});

test('password reset requests on the web routes are rate limited', function (): void {
    foreach (range(1, 5) as $i) {
        $this->postJson('/forgot-password', ['email' => 'nobody@example.com']);
    }

    $this->postJson('/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(429);
});

test('only the upload, payment and form routes carry their limiters', function (): void {
    $limited = collect(Route::getRoutes()->getRoutes())
        ->filter(static fn (RoutingRoute $r): bool => in_array('throttle:admin-uploads', $r->gatherMiddleware(), true))
        ->map(static fn (RoutingRoute $r): string => (string) $r->getName())->sort()->values()->all();

    expect($limited)->toBe([
        'admin.cohorts.classroom.posts.store',
        'admin.content.blog.media', 'admin.content.stories.media', 'admin.content.talent.media', 'admin.content.videos.media',
        'admin.files.store',
    ]);
});

/* ---- sample data ---- */

test('the normal seeder creates no sample people, quotes or certificates in production', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');
    config(['tfn.initial_super_admin.email' => 'boss@example.com', 'tfn.initial_super_admin.password' => 'a-long-password-1']);

    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

    expect(DB::table('talent_profiles')->count())->toBe(0)
        ->and(DB::table('testimonials')->count())->toBe(0)
        ->and(DB::table('certificates')->count())->toBe(0)
        ->and(DB::table('promo_codes')->count())->toBe(0)
        ->and(DB::table('programmes')->count())->toBeGreaterThan(0);
});
