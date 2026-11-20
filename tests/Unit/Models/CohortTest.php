<?php

declare(strict_types=1);

use App\Enums\SettingType;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('cohort computes seats_available accurately', function (): void {
    $cohort = Cohort::factory()->create([
        'seats_total' => 20,
        'seats_reserved' => 3,
        'seats_taken' => 7,
    ]);

    expect($cohort->seats_available)->toBe(10);
});

test('cohort model guard prevents reserved plus taken from exceeding total seats', function (): void {
    $programme = Programme::factory()->create();

    expect(fn (): Cohort => Cohort::factory()->create([
        'programme_id' => $programme->id,
        'seats_total' => 10,
        'seats_reserved' => 6,
        'seats_taken' => 5,
    ]))->toThrow(DomainException::class);

    $validCohort = Cohort::factory()->create([
        'programme_id' => $programme->id,
        'seats_total' => 10,
        'seats_reserved' => 4,
        'seats_taken' => 4,
    ]);

    expect(fn () => $validCohort->update(['seats_reserved' => 7]))
        ->toThrow(DomainException::class);
});

test('cohort database constraint rejects reserved plus taken exceeding total on direct query', function (): void {
    $cohort = Cohort::factory()->create([
        'seats_total' => 10,
        'seats_reserved' => 2,
        'seats_taken' => 3,
    ]);

    expect(fn () => DB::table('cohorts')
        ->where('id', $cohort->id)
        ->update(['seats_taken' => 9]))
        ->toThrow(QueryException::class);
});

test('cohort fee falls back to settings course fee when fee_kobo is null', function (): void {
    Setting::query()->create([
        'key' => 'course_fee_kobo',
        'value' => '17500000',
        'type' => SettingType::Integer,
        'is_public' => true,
    ]);

    $defaultFeeCohort = Cohort::factory()->create(['fee_kobo' => null]);
    $overrideFeeCohort = Cohort::factory()->create(['fee_kobo' => 20_000_000]);

    expect($defaultFeeCohort->effectiveFeeKobo())->toBe(17_500_000)
        ->and($defaultFeeCohort->effectiveMoney()->format())->toBe('NGN 175,000')
        ->and($overrideFeeCohort->effectiveFeeKobo())->toBe(20_000_000)
        ->and($overrideFeeCohort->effectiveMoney()->format())->toBe('NGN 200,000');
});
