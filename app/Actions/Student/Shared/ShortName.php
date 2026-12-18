<?php

declare(strict_types=1);

namespace App\Actions\Student\Shared;

/**
 * How another person is shown to a student: first name and last initial only.
 */
final class ShortName
{
    public static function of(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) < 2) {
            return $parts[0] ?? '';
        }

        return $parts[0].' '.mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)).'.';
    }
}
