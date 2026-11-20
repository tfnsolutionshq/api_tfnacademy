<?php

declare(strict_types=1);

use App\Enums\PromoCodeType;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\PromoCode;
use Carbon\CarbonImmutable;
use Database\Seeders\PromoCodeSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    $this->seed(SettingSeeder::class);
});

test('promo code seeder seeds demo codes idempotently and skips production', function (): void {
    $this->seed(PromoCodeSeeder::class);
    $this->seed(PromoCodeSeeder::class);

    expect(PromoCode::query()->count())->toBe(3)
        ->and(PromoCode::query()->byCode('tfn10')->first()?->value)->toBe(10)
        ->and(PromoCode::query()->byCode('EARLYBIRD')->first()?->value)->toBe(15)
        ->and(PromoCode::query()->byCode('welcome5000')->first()?->value)->toBe(500_000);

    PromoCode::query()->forceDelete();
    app()->detectEnvironment(fn (): string => 'production');
    try {
        $this->artisan('db:seed', ['--class' => PromoCodeSeeder::class, '--force' => true]);
        expect(PromoCode::query()->count())->toBe(0);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

test('validates percent and flat promo codes case-insensitively and caps flat discount at fee', function (): void {
    $this->seed(PromoCodeSeeder::class);

    $cohort = Cohort::factory()->create(['fee_kobo' => 15_000_000]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    // Case-insensitive + trimmed lookup for TFN10 (10%)
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => '  tfn10  ',
        'application_reference' => $application->reference,
    ])
        ->assertOk()
        ->assertJsonPath('data.code', 'TFN10')
        ->assertJsonPath('data.discount_kobo', 1_500_000)
        ->assertJsonPath('data.total_due_kobo', 13_500_000);

    // EARLYBIRD (15%)
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => 'earlybird',
        'application_reference' => $application->reference,
    ])
        ->assertOk()
        ->assertJsonPath('data.discount_kobo', 2_250_000)
        ->assertJsonPath('data.total_due_kobo', 12_750_000);

    // WELCOME5000 (flat 500,000 kobo) on a low-fee cohort (300,000 kobo) -> capped at fee, total due = 0
    $smallCohort = Cohort::factory()->create(['fee_kobo' => 300_000]);
    $smallApp = Application::factory()->create(['cohort_id' => $smallCohort->id]);

    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => 'WELCOME5000',
        'application_reference' => $smallApp->reference,
    ])
        ->assertOk()
        ->assertJsonPath('data.discount_kobo', 300_000)
        ->assertJsonPath('data.total_due_kobo', 0);
});

test('promo validation returns exact friendly errors for empty, unknown, expired, inactive, and maxed codes', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC'));
    $application = Application::factory()->create();

    // Empty / whitespace
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => '   ',
        'application_reference' => $application->reference,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', 'Enter a discount code.');

    // Unknown
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => 'DOESNOTEXIST',
        'application_reference' => $application->reference,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', "That code isn't valid or has expired.");

    // Expired
    PromoCode::factory()->expired()->create(['code' => 'EXPIRED10']);
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => 'EXPIRED10',
        'application_reference' => $application->reference,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', "That code isn't valid or has expired.");

    // Inactive
    PromoCode::factory()->inactive()->create(['code' => 'INACTIVE10']);
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => 'INACTIVE10',
        'application_reference' => $application->reference,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', "That code isn't valid or has expired.");

    // Maxed out
    PromoCode::factory()->create([
        'code' => 'MAXED10',
        'type' => PromoCodeType::Percent,
        'value' => 10,
        'max_redemptions' => 5,
        'redemptions_count' => 5,
    ]);
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => 'MAXED10',
        'application_reference' => $application->reference,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', "That code isn't valid or has expired.");
});

test('promo validation is rate limited to 10 requests per minute per ip', function (): void {
    $this->seed(PromoCodeSeeder::class);
    $application = Application::factory()->create();
    RateLimiter::clear('10.33.44.55');

    for ($i = 0; $i < 10; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.33.44.55'])
            ->postJson('/api/v1/promo-codes/validate', [
                'code' => 'TFN10',
                'application_reference' => $application->reference,
            ])
            ->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.33.44.55'])
        ->postJson('/api/v1/promo-codes/validate', [
            'code' => 'TFN10',
            'application_reference' => $application->reference,
        ])
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
