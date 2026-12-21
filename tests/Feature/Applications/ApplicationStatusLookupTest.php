<?php

declare(strict_types=1);

use App\Enums\LookupGroup;
use App\Models\Application;
use App\Models\LookupOption;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\ScholarshipSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        LookupOptionSeeder::class,
        ProgrammeSeeder::class,
        ScholarshipSeeder::class,
    ]);
});

test('status lookup succeeds with matching email or verification token and hides sensitive fields', function (): void {
    Notification::fake();

    $createResponse = $this->postJson('/api/v1/applications', [
        'type' => 'scholarship',
        'scholarship_code' => 'talent',
        'programme_slug' => 'frontend',
        'starting_point' => 'Beginner',
        'name' => 'Chiamaka Eze',
        'gender' => 'Female',
        'dob' => '2001-04-12',
        'email' => 'chiamaka@example.com',
        'phone' => '08031234567',
        'state' => 'Anambra',
        'address' => '15 Regina Caeli Road, Awka',
        'education_level' => 'University graduate',
        'current_status' => 'Graduate, looking for work',
        'environment' => 'inperson',
        'motivation' => 'I am passionate about building accessible frontend software for local businesses.',
        'supporting_info' => 'Built three portfolio web projects during NYSC.',
        'financial_circumstances' => 'Currently unemployed and relying on family support.',
        'consent' => true,
    ])->assertCreated();

    $reference = (string) $createResponse->json('data.reference');
    $statusToken = (string) $createResponse->json('data.status_token');

    // Lookup with email (case-insensitive)
    $byEmail = $this->getJson("/api/v1/applications/{$reference}?email=CHIAMAKA@EXAMPLE.COM")
        ->assertOk()
        ->assertJsonPath('data.reference', $reference)
        ->assertJsonPath('data.type', 'scholarship')
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.programme.slug', 'frontend')
        ->assertJsonPath('data.scholarship.code', 'talent')
        ->assertJsonPath('data.scholarship.decision', 'pending');

    expect($byEmail->json('data'))->not->toHaveKeys([
        'status_token',
        'status_token_hash',
        'financial_circumstances',
        'motivation',
        'supporting_info',
        'document_path',
        'consent_ip',
        'dob',
        'address',
        'guardian_phone',
        'email',
        'phone',
    ]);

    // Lookup with verification token
    $this->getJson("/api/v1/applications/{$reference}?token={$statusToken}")
        ->assertOk()
        ->assertJsonPath('data.reference', $reference)
        ->assertJsonPath('data.status', 'submitted');
});

test('status lookup rejects wrong email, wrong token, missing verification, and unknown reference', function (): void {
    $application = Application::factory()->create([
        'reference' => 'TFN-98765',
        'email' => 'owner@example.com',
        'status_token_hash' => Application::hashStatusToken('correct-token-value-123456'),
    ]);

    // Open enumeration without email or token is rejected
    $this->getJson("/api/v1/applications/{$application->reference}")
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    // Wrong email rejected uniformly as 404
    $this->getJson("/api/v1/applications/{$application->reference}?email=attacker@example.com")
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    // Wrong token rejected uniformly as 404
    $this->getJson("/api/v1/applications/{$application->reference}?token=wrong-token-value-123456")
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    // Valid token paired with wrong email rejected
    $this->getJson("/api/v1/applications/{$application->reference}?token=correct-token-value-123456&email=attacker@example.com")
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    // Unknown reference with valid-looking email returns 404
    $this->getJson('/api/v1/applications/TFN-00000?email=owner@example.com')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');
});

test('status lookup is rate limited at 10 requests per minute per ip', function (): void {
    $application = Application::factory()->create([
        'reference' => 'TFN-54321',
        'email' => 'owner@example.com',
    ]);

    for ($i = 0; $i < 10; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.99.88.77'])
            ->getJson("/api/v1/applications/{$application->reference}?email=wrong{$i}@example.com")
            ->assertStatus(404);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.99.88.77'])
        ->getJson("/api/v1/applications/{$application->reference}?email=owner@example.com")
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});

test('"Graduate" is an accepted current status', function (): void {
    $this->seed(LookupOptionSeeder::class);
    (require database_path('migrations/2026_12_24_300000_add_graduate_current_status_option.php'))->up();

    expect(LookupOption::query()->forGroup(LookupGroup::CurrentStatuses)->where('is_enabled', true)->pluck('label')->all())
        ->toContain('Graduate', 'Graduate, looking for work');
});
