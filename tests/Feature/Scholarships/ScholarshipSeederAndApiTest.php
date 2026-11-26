<?php

declare(strict_types=1);

use App\Models\Programme;
use App\Models\Scholarship;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\ScholarshipSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        ProgrammeSeeder::class,
        ScholarshipSeeder::class,
    ]);
});

test('scholarship seeder populates all 7 scholarships with uuids and is idempotent', function (): void {
    expect(Scholarship::query()->count())->toBe(7);

    $merit = Scholarship::query()->where('code', 'merit')->firstOrFail();
    expect(Str::isUuid($merit->id))->toBeTrue()
        ->and($merit->percent)->toBe(100)
        ->and($merit->eligibility_rule)->toEqual([
            'type' => 'age_range',
            'min' => 18,
            'max' => 30,
        ]);

    // Modify an existing record and re-run seeder; create-if-missing must not overwrite.
    $merit->update(['description' => 'Custom edited description']);

    $this->seed(ScholarshipSeeder::class);

    expect(Scholarship::query()->count())->toBe(7)
        ->and($merit->fresh()?->description)->toBe('Custom edited description');
});

test('scholarships index returns all 7 active scholarships with computed coverage and balance', function (): void {
    $inactive = Scholarship::factory()->inactive()->create(['code' => 'hidden']);

    $response = $this->getJson('/api/v1/scholarships');

    $response->assertOk()
        ->assertJsonCount(7, 'data')
        ->assertJsonPath('data.0.code', 'merit')
        ->assertJsonPath('data.0.percent', 100)
        ->assertJsonPath('data.0.coverage_kobo', 15_000_000)
        ->assertJsonPath('data.0.balance_kobo', 0)
        ->assertJsonPath('data.2.code', 'women')
        ->assertJsonPath('data.2.percent', 60)
        ->assertJsonPath('data.2.coverage_kobo', 9_000_000)
        ->assertJsonPath('data.2.balance_kobo', 6_000_000)
        ->assertJsonPath('data.1.code', 'community')
        ->assertJsonPath('data.1.percent', 50)
        ->assertJsonPath('data.1.coverage_kobo', 7_500_000)
        ->assertJsonPath('data.1.balance_kobo', 7_500_000)
        ->assertJsonPath('data.3.code', 'talent')
        ->assertJsonPath('data.3.percent', 40)
        ->assertJsonPath('data.3.coverage_kobo', 6_000_000)
        ->assertJsonPath('data.3.balance_kobo', 9_000_000)
        ->assertJsonPath('data.6.code', 'switcher')
        ->assertJsonPath('data.6.percent', 30)
        ->assertJsonPath('data.6.coverage_kobo', 4_500_000)
        ->assertJsonPath('data.6.balance_kobo', 10_500_000);

    $codes = collect($response->json('data'))->pluck('code')->all();
    expect($codes)->not->toContain($inactive->code);
});

test('scholarship show returns computed coverage for default fee and cohort fee override, and 404 for unknown or inactive', function (): void {
    $this->getJson('/api/v1/scholarships/women')
        ->assertOk()
        ->assertJsonPath('data.code', 'women')
        ->assertJsonPath('data.percent', 60)
        ->assertJsonPath('data.course_fee_kobo', 15_000_000)
        ->assertJsonPath('data.coverage_kobo', 9_000_000)
        ->assertJsonPath('data.coverage', 'NGN 90,000')
        ->assertJsonPath('data.balance_kobo', 6_000_000)
        ->assertJsonPath('data.balance', 'NGN 60,000')
        ->assertJsonPath('data.currency', 'NGN');

    $frontend = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $frontend->openCohort()->firstOrFail()->update(['fee_kobo' => 20_000_000]);

    $this->getJson('/api/v1/scholarships/women?programme=frontend')
        ->assertOk()
        ->assertJsonPath('data.course_fee_kobo', 20_000_000)
        ->assertJsonPath('data.coverage_kobo', 12_000_000)
        ->assertJsonPath('data.balance_kobo', 8_000_000);

    $this->getJson('/api/v1/scholarships/unknown')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    Scholarship::factory()->inactive()->create(['code' => 'archived']);
    $this->getJson('/api/v1/scholarships/archived')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');
});
