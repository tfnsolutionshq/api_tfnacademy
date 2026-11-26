<?php

declare(strict_types=1);

use App\Jobs\ProcessPaystackWebhookJob;
use App\Services\Alerts\GoogleChatAlerter;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    config([
        'alerts.google_chat.webhook_url' => 'https://chat.example.test/hook?key=secret-key',
        'alerts.cache_store' => 'array',
    ]);
    Http::fake();
});

/**
 * @return list<string> the text of every alert posted
 */
function alertsSent(): array
{
    return Http::recorded()->map(static fn (array $pair): string => (string) $pair[0]['text'])->values()->all();
}

function failedJob(string $name, string $id): JobFailed
{
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('resolveName')->andReturn($name);
    $job->shouldReceive('uuid')->andReturn($id);

    return new JobFailed('database', $job, new RuntimeException('secret detail ada@example.com'));
}

test('tests never use the real webhook', function (): void {
    expect(env('GOOGLE_CHAT_WEBHOOK_URL'))->toBeEmpty();
});

test('an unexpected error raises one alert without its message or any personal data', function (): void {
    Route::get('api/v1/boom/{email}', static fn () => throw new RuntimeException('Bad value ada@example.com 08031234567'));

    $this->getJson('/api/v1/boom/ada@example.com')->assertStatus(500);
    $this->getJson('/api/v1/boom/ada@example.com')->assertStatus(500);

    expect(alertsSent())->toHaveCount(1)
        ->and(alertsSent()[0])->toContain('RuntimeException', 'api/v1/boom/{email}', 'AlertsTest.php')
        ->not->toContain('ada@example.com', '08031234567', 'Bad value');
});

test('different problems alert separately, up to the hourly limit', function (): void {
    config(['alerts.max_per_hour' => 2]);
    $alerter = app(GoogleChatAlerter::class);

    foreach (['one', 'two', 'three'] as $problem) {
        $alerter->send('Problem', [], $problem);
    }

    expect(alertsSent())->toHaveCount(2);
});

test('ordinary refusals are not alerts', function (): void {
    report(ValidationException::withMessages(['x' => 'y']));
    report(new ModelNotFoundException);
    $this->getJson('/api/v1/nothing-here')->assertNotFound();
    $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();

    expect(alertsSent())->toBe([]);
});

test('no webhook means no alerts', function (): void {
    config(['alerts.google_chat.webhook_url' => '']);

    report(new RuntimeException('x'));
    $this->artisan('alerts:test')->assertFailed();

    Http::assertNothingSent();
});

test('a failing webhook never breaks the caller and never logs the URL', function (): void {
    Http::fake(static fn () => throw new RuntimeException('Cannot reach https://chat.example.test/hook?key=secret-key'));
    Log::spy();

    expect(app(GoogleChatAlerter::class)->send('Problem', [], 'x'))->toBeFalse();

    Log::shouldHaveReceived('warning')->withArgs(
        static fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), 'secret-key'),
    )->once();
});

test('a failed job alerts, and every lost payment notice is reported', function (): void {
    event(failedJob('App\\Notifications\\SomethingNotification', 'a-1'));
    event(failedJob('App\\Notifications\\SomethingNotification', 'a-2'));
    event(failedJob(ProcessPaystackWebhookJob::class, 'p-1'));
    event(failedJob(ProcessPaystackWebhookJob::class, 'p-2'));

    $alerts = alertsSent();

    expect($alerts)->toHaveCount(3)
        ->and($alerts[0])->toContain('SomethingNotification', 'queue:retry a-1')
        ->and($alerts[1])->toContain('Money may have been received', 'queue:retry p-1')
        ->and(implode(' ', $alerts))->not->toContain('ada@example.com', 'secret detail');
});

test('a failed scheduled task alerts', function (): void {
    $task = app(Schedule::class)->command('reminders:send');

    event(new ScheduledTaskFailed($task, new RuntimeException('x')));

    expect(alertsSent())->toHaveCount(1)
        ->and(alertsSent()[0])->toContain('reminders:send');
});

test('the health check is quiet when all is well and reports a stalled queue worker', function (): void {
    Storage::fake('local');
    config(['queue.default' => 'database']);

    $this->artisan('alerts:health')->assertSuccessful();
    expect(alertsSent())->toBe([]);

    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
        'available_at' => now()->subMinutes(30)->getTimestamp(), 'created_at' => now()->subMinutes(30)->getTimestamp(),
    ]);
    $this->artisan('alerts:health')->assertSuccessful();

    expect(alertsSent())->toHaveCount(1)
        ->and(alertsSent()[0])->toContain('queue', 'worker');
});

test('the test command posts to the configured space', function (): void {
    $this->artisan('alerts:test')->assertSuccessful();

    Http::assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://chat.example.test/'));
});

test('the health check is scheduled', function (): void {
    $commands = collect(app(Schedule::class)->events())->map(static fn ($event): string => (string) $event->command);

    expect($commands->contains(static fn (string $c): bool => str_contains($c, 'alerts:health')))->toBeTrue();
});
