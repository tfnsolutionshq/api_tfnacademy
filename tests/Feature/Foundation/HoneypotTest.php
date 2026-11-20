<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::post('/api/v1/_test/honeypot', fn () => response()->json(['data' => ['ok' => true]]))
        ->middleware(['api', 'honeypot']);

    Route::post('/api/v1/_test/honeypot-custom', fn () => response()->json(['data' => ['ok' => true]]))
        ->middleware(['api', 'honeypot:company_url']);
});

test('honeypot middleware allows requests without filled trap field', function (): void {
    $this->postJson('/api/v1/_test/honeypot', [
        'name' => 'Adaeze Okafor',
        'website' => '',
    ])->assertOk()
        ->assertJsonPath('data.ok', true);
});

test('honeypot middleware rejects populated trap field with 422 validation envelope', function (): void {
    $this->postJson('/api/v1/_test/honeypot', [
        'name' => 'Bot',
        'website' => 'https://spam.example.com',
    ])->assertUnprocessable()
        ->assertJson([
            'message' => 'Unable to process submission.',
            'errors' => [
                'website' => ['Submission rejected.'],
            ],
            'code' => 'VALIDATION_FAILED',
        ]);
});

test('honeypot middleware supports configurable custom field name', function (): void {
    $this->postJson('/api/v1/_test/honeypot-custom', [
        'company_url' => 'https://spam.example.com',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure([
            'message',
            'errors' => ['company_url'],
            'code',
        ]);
});
