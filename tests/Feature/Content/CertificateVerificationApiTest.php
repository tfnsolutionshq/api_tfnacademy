<?php

declare(strict_types=1);

use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\Programme;
use Carbon\CarbonImmutable;
use Database\Seeders\CertificateSeeder;
use Database\Seeders\ProgrammeSeeder;

beforeEach(function (): void {
    $this->seed([
        ProgrammeSeeder::class,
        CertificateSeeder::class,
    ]);
});

test('certificate verify returns minimal fields case-insensitively with whitespace trimmed', function (): void {
    $response = $this->getJson('/api/v1/certificates/verify/%20tfn-cert-0001%20');

    $response->assertOk()
        ->assertJsonPath('data.number', 'TFN-CERT-0001')
        ->assertJsonPath('data.holder_name', 'Chiamaka Obi')
        ->assertJsonPath('data.programme', 'Frontend Development')
        ->assertJsonPath('data.level', 'Beginner')
        ->assertJsonPath('data.status', 'valid');

    expect(array_keys($response->json('data')))->toBe([
        'number',
        'holder_name',
        'programme',
        'level',
        'issued_at',
        'status',
    ]);
});

test('revoked certificate returns status revoked without exposing revoke reason', function (): void {
    $programme = Programme::query()->where('slug', 'cloud')->firstOrFail();

    Certificate::factory()->revoked('Academic misconduct')->create([
        'number' => 'tfn-cert-0099',
        'holder_name' => 'Sample Revoked Holder',
        'programme_id' => $programme->id,
        'level' => 'Advanced',
        'issued_at' => CarbonImmutable::parse('2026-09-01 00:00:00', 'UTC'),
    ]);

    $response = $this->getJson('/api/v1/certificates/verify/TFN-CERT-0099');

    $response->assertOk()
        ->assertJsonPath('data.number', 'TFN-CERT-0099')
        ->assertJsonPath('data.status', CertificateStatus::Revoked->value);

    expect($response->json('data'))->not->toHaveKeys(['revoke_reason', 'revoked_at', 'id', 'programme_id']);
});

test('unknown or blank certificate number returns friendly 404 response', function (): void {
    $this->getJson('/api/v1/certificates/verify/TFN-CERT-9999')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND')
        ->assertJson(fn ($json) => $json
            ->where('code', 'NOT_FOUND')
            ->where('message', fn (string $msg): bool => str_contains($msg, "We couldn't verify that"))
            ->etc());

    $this->getJson('/api/v1/certificates/verify/%20%20')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');
});

test('certificate verify is throttled to 10 requests per minute per ip', function (): void {
    for ($i = 0; $i < 10; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.60.1.5'])
            ->getJson('/api/v1/certificates/verify/TFN-CERT-0001')
            ->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.60.1.5'])
        ->getJson('/api/v1/certificates/verify/TFN-CERT-0001')
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
