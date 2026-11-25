<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;

/**
 * Hub opening and closing times (HH:MM, Lagos). Staff-editable settings with safe defaults.
 */
final class HubHours
{
    private const DEFAULT_OPEN = '08:00';

    private const DEFAULT_CLOSE = '18:00';

    /**
     * @return array{opening_time: string, closing_time: string}
     */
    public static function current(): array
    {
        $stored = Setting::query()->whereIn('key', ['hub.opening_time', 'hub.closing_time'])->pluck('value', 'key');

        $open = self::valid($stored->get('hub.opening_time')) ?? self::DEFAULT_OPEN;
        $close = self::valid($stored->get('hub.closing_time'))
            ?? self::valid(config('tfn.hub_closing_time'))
            ?? self::DEFAULT_CLOSE;

        // An impossible pair (only reachable by editing the two settings separately) falls back to the defaults.
        return $open < $close
            ? ['opening_time' => $open, 'closing_time' => $close]
            : ['opening_time' => self::DEFAULT_OPEN, 'closing_time' => self::DEFAULT_CLOSE];
    }

    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    private static function valid(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : null;
    }
}
