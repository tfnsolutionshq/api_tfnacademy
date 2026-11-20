<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Computes reading time in minutes from structured blog body blocks.
 */
final class ReadTimeCalculator
{
    private const WORDS_PER_MINUTE = 200;

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    public static function minutesFromBody(array $blocks): int
    {
        $parts = [];

        foreach ($blocks as $block) {
            if (isset($block['text']) && is_string($block['text'])) {
                $parts[] = $block['text'];
            }

            if (isset($block['items']) && is_array($block['items'])) {
                foreach ($block['items'] as $item) {
                    if (is_string($item)) {
                        $parts[] = $item;
                    }
                }
            }
        }

        $text = trim(implode(' ', $parts));
        if ($text === '') {
            return 1;
        }

        $wordCount = str_word_count($text);

        return max(1, (int) ceil($wordCount / self::WORDS_PER_MINUTE));
    }

    public static function parseLabel(?string $label): ?int
    {
        if ($label === null) {
            return null;
        }

        if (preg_match('/(\d+)/', $label, $matches) === 1) {
            $minutes = (int) $matches[1];

            return $minutes > 0 ? $minutes : null;
        }

        return null;
    }
}
