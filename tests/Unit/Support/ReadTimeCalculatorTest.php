<?php

declare(strict_types=1);

use App\Support\ReadTimeCalculator;

test('read time calculator computes minutes from structured body blocks', function (): void {
    $shortBody = [
        ['type' => 'paragraph', 'text' => 'Short intro paragraph.'],
    ];

    $longText = implode(' ', array_fill(0, 450, 'word'));
    $longBody = [
        ['type' => 'heading', 'text' => 'Section One'],
        ['type' => 'paragraph', 'text' => $longText],
        ['type' => 'list', 'items' => ['First item', 'Second item']],
    ];

    expect(ReadTimeCalculator::minutesFromBody([]))->toBe(1)
        ->and(ReadTimeCalculator::minutesFromBody($shortBody))->toBe(1)
        ->and(ReadTimeCalculator::minutesFromBody($longBody))->toBe(3)
        ->and(ReadTimeCalculator::parseLabel('5 min read'))->toBe(5)
        ->and(ReadTimeCalculator::parseLabel(null))->toBeNull();
});
