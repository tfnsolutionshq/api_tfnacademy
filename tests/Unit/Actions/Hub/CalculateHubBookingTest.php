<?php

declare(strict_types=1);

use App\Actions\Hub\CalculateHubBooking;
use App\Enums\HubPlan;
use Carbon\CarbonImmutable;
use Database\Seeders\HubSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(HubSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-01-10 10:00:00', 'Africa/Lagos'));
});

test('computes end_date accurately across all plans including 31 Jan month-end clamping and annual boundaries', function (
    string $plan,
    int $units,
    string $startDate,
    string $startTime,
    string $expectedEndDate,
    string $expectedEndTime,
): void {
    $result = app(CalculateHubBooking::class)->handle([
        'space' => 'training',
        'plan' => $plan,
        'units' => $units,
        'guests' => 10,
        'start_date' => $startDate,
        'start_time' => $startTime,
    ]);

    expect($result['end_date'])->toBe($expectedEndDate)
        ->and($result['end_time'])->toBe($expectedEndTime);
})->with([
    'hourly same day' => ['hourly', 3, '2026-01-15', '09:00', '2026-01-15', '12:00'],
    'hourly ending right at 18:00' => ['hourly', 1, '2026-01-15', '17:00', '2026-01-15', '18:00'],
    'daily single day' => ['daily', 1, '2026-01-15', '09:00', '2026-01-15', '18:00'],
    'daily multi-day across month boundary' => ['daily', 5, '2026-01-29', '09:00', '2026-02-02', '18:00'],
    'monthly 31 Jan + 1 month non-leap year clamps to 28 Feb - 1 day' => ['monthly', 1, '2026-01-31', '09:00', '2026-02-27', '18:00'],
    'monthly 31 Jan + 1 month leap year clamps to 29 Feb - 1 day' => ['monthly', 1, '2028-01-31', '09:00', '2028-02-28', '18:00'],
    'monthly 1 Mar + 1 month' => ['monthly', 1, '2026-03-01', '09:00', '2026-03-31', '18:00'],
    'monthly 31 May + 1 month clamps to 30 Jun - 1 day' => ['monthly', 1, '2026-05-31', '09:00', '2026-06-29', '18:00'],
    'annual 1 Jan + 1 year' => ['annual', 1, '2026-01-10', '10:00', '2027-01-09', '18:00'],
    'annual 29 Feb leap day + 1 year clamps to 28 Feb - 1 day' => ['annual', 1, '2028-02-29', '09:00', '2029-02-27', '18:00'],
    'annual 28 Feb + 1 leap year' => ['annual', 1, '2027-02-28', '09:00', '2028-02-27', '18:00'],
    'annual 5 units max' => ['annual', 5, '2026-06-15', '08:30', '2031-06-14', '18:00'],
]);

test('computes seats and total_kobo as price x units x seats for each space', function (
    string $space,
    string $plan,
    int $units,
    int $guests,
    int $expectedSeats,
    int $expectedTotalKobo,
): void {
    $result = app(CalculateHubBooking::class)->handle([
        'space' => $space,
        'plan' => $plan,
        'units' => $units,
        'guests' => $guests,
        'start_date' => '2026-01-20',
        'start_time' => '09:00',
    ]);

    expect($result['seats'])->toBe($expectedSeats)
        ->and($result['total']->kobo())->toBe($expectedTotalKobo);
})->with([
    'training room hourly ignores guest multiplier' => ['training', 'hourly', 3, 28, 1, 3_000_000],
    'training room daily' => ['training', 'daily', 2, 20, 1, 10_000_000],
    'flexi desk daily multiplies by seats' => ['flexi', 'daily', 4, 5, 5, 7_000_000],
    'flexi desk monthly multiplies by seats' => ['flexi', 'monthly', 2, 3, 3, 24_000_000],
    'meeting room hourly ignores guest multiplier' => ['meeting', 'hourly', 4, 10, 1, 2_000_000],
    'meeting room annual' => ['meeting', 'annual', 1, 8, 1, 380_000_000],
]);

test('enforces hourly 18:00 cutoff, non-hourly before 18:00, flexi no hourly, max units, guests, and past dates', function (
    array $overrides,
    string $expectedErrorKey,
): void {
    $payload = array_merge([
        'space' => 'training',
        'plan' => HubPlan::Hourly->value,
        'units' => 1,
        'guests' => 1,
        'start_date' => '2026-01-15',
        'start_time' => '09:00',
    ], $overrides);

    try {
        app(CalculateHubBooking::class)->handle($payload);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($expectedErrorKey);
    }
})->with([
    'hourly 17:30 + 1h exceeds 18:00' => [['start_time' => '17:30', 'units' => 1], 'start_time'],
    'hourly at 18:00 rejected' => [['start_time' => '18:00', 'units' => 1], 'start_time'],
    'daily at 18:00 rejected' => [['plan' => 'daily', 'start_time' => '18:00'], 'start_time'],
    'flexi hourly rejected' => [['space' => 'flexi', 'plan' => 'hourly'], 'plan'],
    'hourly units over 10 rejected' => [['plan' => 'hourly', 'units' => 11, 'start_time' => '08:00'], 'units'],
    'daily units over 30 rejected' => [['plan' => 'daily', 'units' => 31], 'units'],
    'monthly units over 12 rejected' => [['plan' => 'monthly', 'units' => 13], 'units'],
    'annual units over 5 rejected' => [['plan' => 'annual', 'units' => 6], 'units'],
    'training guests over 28 rejected' => [['space' => 'training', 'guests' => 29], 'guests'],
    'flexi guests over 12 rejected' => [['space' => 'flexi', 'plan' => 'daily', 'guests' => 13], 'guests'],
    'meeting guests over 10 rejected' => [['space' => 'meeting', 'guests' => 11], 'guests'],
    'past date rejected' => [['start_date' => '2026-01-09'], 'start_date'],
]);
