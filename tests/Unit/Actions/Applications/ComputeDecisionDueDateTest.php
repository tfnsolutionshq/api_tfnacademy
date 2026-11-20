<?php

declare(strict_types=1);

use App\Actions\Applications\ComputeDecisionDueDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('computes decision due date 5 working days ahead skipping saturdays and sundays', function (
    string $submittedAt,
    string $expectedDueAt,
): void {
    $this->travelTo(CarbonImmutable::parse($submittedAt, 'UTC'));

    $action = app(ComputeDecisionDueDate::class);
    $due = $action->handle();

    expect($due->toIso8601String())->toBe(CarbonImmutable::parse($expectedDueAt, 'UTC')->toIso8601String())
        ->and($due->isWeekend())->toBeFalse();
})->with([
    'monday skips next weekend? no, lands next monday' => ['2026-11-16 10:00:00', '2026-11-23 10:00:00'],
    'wednesday skips sat & sun, lands next wednesday' => ['2026-11-18 14:30:00', '2026-11-25 14:30:00'],
    'friday skips sat & sun, lands next friday' => ['2026-11-20 09:15:00', '2026-11-27 09:15:00'],
    'saturday skips sun, counts mon-fri, lands friday' => ['2026-11-21 12:00:00', '2026-11-27 12:00:00'],
    'sunday counts mon-fri, lands friday' => ['2026-11-22 18:45:00', '2026-11-27 18:45:00'],
]);

test('throws on negative working days', function (): void {
    $action = app(ComputeDecisionDueDate::class);

    expect(fn () => $action->handle(CarbonImmutable::now('UTC'), -1))
        ->toThrow(InvalidArgumentException::class);
});
