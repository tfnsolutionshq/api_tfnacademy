<?php

declare(strict_types=1);

use App\Support\Calendar\Ics;
use Carbon\CarbonImmutable;

test('text escaping covers backslash, semicolon, comma and line breaks, and drops control characters', function (): void {
    expect(Ics::escape('a,b;c\\d'))->toBe('a\\,b\\;c\\\\d')
        ->and(Ics::escape("one\ntwo\r\nthree\rfour"))->toBe('one\\ntwo\\nthree\\nfour')
        ->and(Ics::escape("bell\x07 nul\x00 esc\x1B"))->toBe('bell nul esc')
        ->and(Ics::escape("tab\there"))->toBe("tab\there")
        ->and(Ics::escape('Ünïcödé ✓'))->toBe('Ünïcödé ✓');
});

test('a URL value cannot carry line breaks, spaces or control characters', function (): void {
    expect(Ics::raw("https://x.test/a b\r\nEND:VEVENT"))->toBe('https://x.test/abEND:VEVENT')
        ->and(Ics::raw("https://x.test/a\x00"))->toBe('https://x.test/a');
});

test('timestamps are written in UTC with a Z, whatever zone the moment is in', function (): void {
    expect(Ics::utc(CarbonImmutable::parse('2026-03-12 09:00:00', 'Africa/Lagos')))->toBe('20260312T080000Z')
        ->and(Ics::utc(CarbonImmutable::parse('2026-03-12 00:30:00', 'Africa/Lagos')))->toBe('20260311T233000Z')
        ->and(Ics::utc(CarbonImmutable::parse('2026-12-31 23:59:59', 'UTC')))->toBe('20261231T235959Z');
});

test('folding never exceeds 75 octets, keeps whole characters, and unfolds to the original', function (): void {
    expect(Ics::fold('SHORT:line'))->toBe('SHORT:line');

    foreach ([str_repeat('a', 200), 'X:'.str_repeat('é', 100), 'X:'.str_repeat('✓', 80), 'X:'.str_repeat('😀', 40), str_repeat('a', 75), str_repeat('a', 76)] as $line) {
        $folded = Ics::fold($line);

        foreach (explode("\r\n", $folded) as $physical) {
            expect(strlen($physical))->toBeLessThanOrEqual(75)->and(mb_check_encoding($physical, 'UTF-8'))->toBeTrue();
        }

        expect(str_replace("\r\n ", '', $folded))->toBe($line);
    }

    expect(Ics::fold(str_repeat('a', 75)))->toBe(str_repeat('a', 75))
        ->and(Ics::fold(str_repeat('a', 76)))->toBe(str_repeat('a', 75)."\r\n a");
});
