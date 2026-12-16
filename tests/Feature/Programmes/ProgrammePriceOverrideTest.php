<?php

declare(strict_types=1);

use App\Actions\Payments\CalculateFee;
use App\Models\Application;
use App\Models\Programme;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\SettingSeeder;

beforeEach(function (): void {
    $this->seed([SettingSeeder::class, ProgrammeSeeder::class]);
    $this->programme = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $this->cohort = $this->programme->openCohort()->firstOrFail();
    $this->cohort->update(['fee_kobo' => null]);
});

function setProgrammeOverride(?string $naira, $test): void
{
    $test->putJson("/api/v1/admin/programmes/{$test->programme->id}/website", ['price_override' => $naira])->assertOk();
}

test('a price set in the admin shows on the public programme page straight away, with the same response shape', function (): void {
    $before = $this->getJson('/api/v1/programmes/frontend')->assertOk()->assertJsonPath('data.fee_kobo', 15_000_000);
    actingAsRole('content-manager');

    setProgrammeOverride('175000.50', $this);

    $after = $this->getJson('/api/v1/programmes/frontend')
        ->assertOk()
        ->assertJsonPath('data.fee_kobo', 17_500_050)
        ->assertJsonPath('data.fee', 'NGN 175,000.50');

    expect(array_keys($after->json('data')))->toBe(array_keys($before->json('data')));

    // Clearing it returns to the standard fee.
    setProgrammeOverride(null, $this);
    $this->getJson('/api/v1/programmes/frontend')->assertJsonPath('data.fee_kobo', 15_000_000);
});

test('a cohort with its own fee keeps it over the programme price', function (): void {
    actingAsRole('content-manager');
    setProgrammeOverride('175000', $this);
    $this->cohort->update(['fee_kobo' => 22_500_000]);

    $this->getJson('/api/v1/programmes/frontend')->assertJsonPath('data.fee_kobo', 22_500_000);
    expect($this->cohort->fresh()->effectiveFeeKobo())->toBe(22_500_000);
});

test('the programme price is what a new payment is calculated from', function (): void {
    $this->programme->update(['price_override_kobo' => 17_500_000]);
    $application = Application::factory()->create(['programme_id' => $this->programme->id, 'cohort_id' => $this->cohort->id]);

    $result = app(CalculateFee::class)->handle($application);

    expect($result['fee']->kobo())->toBe(17_500_000)
        ->and($result['amount_due']->kobo())->toBe(17_500_000);
});

test('without an override or cohort fee the standard fee still applies', function (): void {
    expect($this->cohort->fresh()->effectiveFeeKobo())->toBe(15_000_000)
        ->and($this->cohort->fresh()->effectiveFeeKobo(null, $this->programme))->toBe(15_000_000);
});

test('the admin cohort list reports the programme price as the effective fee', function (): void {
    actingAsRole('super-admin');
    $this->programme->update(['price_override_kobo' => 17_500_000]);

    $row = collect($this->getJson('/api/v1/admin/cohorts?per_page=100')->assertOk()->json('data'))->firstWhere('id', $this->cohort->id);

    expect($row['effective_fee_kobo'])->toBe(17_500_000)->and($row['fee_kobo'])->toBeNull();
});

test('the programme price applies when there is no cohort, and the standard fee when there is no price', function (): void {
    $this->cohort->delete();
    $application = Application::factory()->create(['programme_id' => $this->programme->id, 'cohort_id' => null]);
    $fee = fn (): int => app(CalculateFee::class)->handle($application->fresh())['fee']->kobo();

    expect($fee())->toBe(15_000_000);

    $this->programme->update(['price_override_kobo' => 17_500_000]);

    expect($fee())->toBe(17_500_000);
    $this->getJson('/api/v1/programmes/frontend')->assertOk()->assertJsonPath('data.fee_kobo', 17_500_000);
});
