<?php

declare(strict_types=1);

namespace App\Actions\Student\Streak;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Which calendar day a moment belongs to for streaks: the day in the academy timezone (config `tfn.display_timezone`,
 * Africa/Lagos), never the UTC day. So a class done at 00:30 Lagos is on the new day even though it is still 23:30 UTC on
 * the old one. Days are handled as `Y-m-d` strings.
 */
final class LearningDay
{
    public static function zone(): string
    {
        return (string) config('tfn.display_timezone', 'Africa/Lagos');
    }

    public static function of(CarbonInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::zone())->toDateString();
    }

    public static function today(): string
    {
        return self::of(now());
    }

    public static function before(string $day): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $day, 'UTC')->subDay()->toDateString();
    }
}
