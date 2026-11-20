<?php

declare(strict_types=1);

use App\Enums\CareerApplicationStatus;
use App\Models\CareerApplication;
use App\Notifications\CareerApplicationConfirmationNotification;
use App\Notifications\InternalCareerApplicationAlertNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function validCareerPayload(array $overrides = []): array
{
    return array_merge([
        'role_code' => 'r1',
        'name' => 'Tunde Adeyemi',
        'email' => 'Tunde.Adeyemi@Example.com',
        'phone' => '+234 803 444 5555',
        'link' => 'https://github.com/tunde-adeyemi',
        'message' => 'I have 5 years of experience teaching React and Node.js through hands-on projects.',
    ], $overrides);
}

test('submits career application with multipart CV stored privately with random UUID name and queues notifications', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 14:00:00', 'UTC'));
    Notification::fake();
    Storage::fake('local');

    $cv = UploadedFile::fake()->create('my-secret-resume.pdf', 512, 'application/pdf');

    $response = $this->post('/api/v1/careers/applications', validCareerPayload([
        'cv' => $cv,
        'consent' => true,
    ]), [
        'Accept' => 'application/json',
        'REMOTE_ADDR' => '102.89.10.99',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'new')
        ->assertJsonPath('data.role_code', 'r1')
        ->assertJsonPath('data.has_cv', true);

    $reference = (string) $response->json('data.reference');
    expect($reference)->toMatch('/^CAR-\d{5}$/')
        ->and($response->json('data'))->not->toHaveKeys(['cv_path', 'consent_ip', 'notes', 'assigned_to']);

    $application = CareerApplication::query()->where('reference', $reference)->firstOrFail();

    expect($application->status)->toBe(CareerApplicationStatus::New)
        ->and($application->email)->toBe('tunde.adeyemi@example.com')
        ->and($application->cv_path)->toStartWith('careers/cvs/')
        ->and($application->cv_path)->toEndWith('.pdf')
        ->and($application->cv_path)->not->toContain('my-secret-resume')
        ->and($application->consent_at?->toIso8601String())->toBe('2026-11-20T14:00:00+00:00')
        ->and($application->consent_ip)->toBe('102.89.10.99');

    Storage::disk('local')->assertExists((string) $application->cv_path);

    Notification::assertSentTo($application, CareerApplicationConfirmationNotification::class);
    Notification::assertSentOnDemand(
        InternalCareerApplicationAlertNotification::class,
        fn (InternalCareerApplicationAlertNotification $n, array $channels, object $notifiable): bool => ($notifiable->routes['mail'] ?? null) === config('tfn.mailboxes.careers'),
    );
});

test('supports general career application without CV and accepts DOC and DOCX uploads', function (): void {
    Queue::fake();
    Storage::fake('local');

    $payload = validCareerPayload();
    unset($payload['role_code'], $payload['link']);
    $payload['role'] = 'general';

    $this->postJson('/api/v1/careers/applications', $payload)
        ->assertCreated()
        ->assertJsonPath('data.role_code', 'general')
        ->assertJsonPath('data.has_cv', false);

    Queue::assertPushed(SendQueuedNotifications::class, 2);

    $docx = UploadedFile::fake()->create(
        'resume.docx',
        256,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    );

    $docxResponse = $this->post('/api/v1/careers/applications', validCareerPayload([
        'cv' => $docx,
    ]), ['Accept' => 'application/json']);

    $docxResponse->assertCreated()->assertJsonPath('data.has_cv', true);
});

test('enforces all career application validation rules including CV mime and 5 MB limit', function (
    array $overrides,
    string $field,
): void {
    Storage::fake('local');

    $this->post('/api/v1/careers/applications', validCareerPayload($overrides), ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'missing role_code' => [['role_code' => ''], 'role_code'],
    'invalid role_code characters' => [['role_code' => 'role with spaces!'], 'role_code'],
    'single word name' => [['name' => 'Tunde'], 'name'],
    'invalid email' => [['email' => 'not-valid'], 'email'],
    'invalid phone' => [['phone' => 'abc123'], 'phone'],
    'invalid link url' => [['link' => 'ftp://invalid.example.com'], 'link'],
    'under minimum message' => [['message' => 'Too short'], 'message'],
    'invalid cv mime (image)' => [['cv' => UploadedFile::fake()->image('avatar.jpg')], 'cv'],
    'invalid cv mime (text)' => [['cv' => UploadedFile::fake()->create('notes.txt', 50, 'text/plain')], 'cv'],
    'cv exceeds 5 MB' => [['cv' => UploadedFile::fake()->create('huge.pdf', 5121, 'application/pdf')], 'cv'],
]);

test('career application rejects honeypot and enforces 5/min rate limit', function (): void {
    Notification::fake();

    $this->postJson('/api/v1/careers/applications', validCareerPayload([
        'website' => 'https://bot.example.com',
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['website']]);

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.40.5.1'])
            ->postJson('/api/v1/careers/applications', validCareerPayload([
                'email' => "applicant{$i}@example.com",
            ]))
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.40.5.1'])
        ->postJson('/api/v1/careers/applications', validCareerPayload([
            'email' => 'applicant6@example.com',
        ]))
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
