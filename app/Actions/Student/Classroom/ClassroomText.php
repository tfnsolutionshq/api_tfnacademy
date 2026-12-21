<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

/**
 * Cleans what a learner typed before it is stored. Nothing is stripped that a coding student may legitimately post
 * (angle brackets, quotes, code): the API returns the text as plain JSON text, and every screen must show it as text,
 * never as HTML. What is removed is what has no place in a message: control characters, and stray carriage returns.
 */
final class ClassroomText
{
    public static function clean(string $text): string
    {
        // Invalid UTF-8 would break JSON output.
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Control characters except newline and tab (NUL, bell, escape, DEL ...).
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        return trim($text);
    }
}
