<?php

declare(strict_types=1);

namespace App\Support\Calendar;

use Carbon\CarbonInterface;

/**
 * The few rules of iCalendar (RFC 5545) the schedule needs, in one place: text escaping, line folding at 75 octets and
 * UTC timestamps. Lines are joined with CRLF, always.
 */
final class Ics
{
    public const EOL = "\r\n";

    /**
     * Escapes a TEXT value: backslash, semicolon, comma and line breaks; control characters are dropped.
     */
    public static function escape(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $clean);
    }

    /**
     * A value that is not TEXT (a URL): no line breaks, spaces or control characters may survive.
     */
    public static function raw(string $value): string
    {
        return preg_replace('/[\x00-\x20\x7F]/u', '', $value) ?? '';
    }

    /**
     * `20260110T080000Z`
     */
    public static function utc(CarbonInterface $moment): string
    {
        return $moment->copy()->utc()->format('Ymd\THis\Z');
    }

    /**
     * Folds a content line so no line is longer than 75 octets, never splitting a multibyte character. Continuation
     * lines start with one space.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $lines = [];
        $current = '';
        $limit = 75;

        foreach (mb_str_split($line, 1, 'UTF-8') as $character) {
            if (strlen($current) + strlen($character) > $limit) {
                $lines[] = $current;
                $current = '';
                // A continuation line spends one octet on its leading space.
                $limit = 74;
            }

            $current .= $character;
        }

        $lines[] = $current;

        return implode(self::EOL.' ', $lines);
    }
}
