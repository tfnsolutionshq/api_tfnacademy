<?php

declare(strict_types=1);

use App\Actions\Scholarships\ComputeScholarshipCoverage;
use App\Models\Scholarship;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('computes coverage and balance accurately for 100%, 60%, 50%, 40%, and 30%', function (
    int $percent,
    int $expectedCoverageKobo,
    int $expectedBalanceKobo,
): void {
    $scholarship = Scholarship::factory()->make(['percent' => $percent]);
    $action = app(ComputeScholarshipCoverage::class);

    $result = $action->handle($scholarship, 15_000_000, 'NGN');

    expect($result['course_fee']->kobo())->toBe(15_000_000)
        ->and($result['coverage']->kobo())->toBe($expectedCoverageKobo)
        ->and($result['balance']->kobo())->toBe($expectedBalanceKobo)
        ->and($result['coverage']->kobo() + $result['balance']->kobo())->toBe(15_000_000);
})->with([
    '100 percent (merit)' => [100, 15_000_000, 0],
    '60 percent (women)' => [60, 9_000_000, 6_000_000],
    '50 percent (community/young/inclusion)' => [50, 7_500_000, 7_500_000],
    '40 percent (talent)' => [40, 6_000_000, 9_000_000],
    '30 percent (switcher)' => [30, 4_500_000, 10_500_000],
]);

test('falls back to configured setting course fee and rounds odd kobo half-up without floats', function (): void {
    Setting::factory()->create([
        'key' => 'course_fee_kobo',
        'value' => '101',
    ]);

    $scholarship = Scholarship::factory()->make(['percent' => 50]);
    $action = app(ComputeScholarshipCoverage::class);

    $result = $action->handle($scholarship);

    expect($result['course_fee']->kobo())->toBe(101)
        ->and($result['coverage']->kobo())->toBe(51)
        ->and($result['balance']->kobo())->toBe(50);
});
