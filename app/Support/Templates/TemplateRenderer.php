<?php

declare(strict_types=1);

namespace App\Support\Templates;

use App\Enums\TemplateKey;

/**
 * Plain placeholder replacement. Templates are never evaluated as code.
 */
final class TemplateRenderer
{
    private const PLACEHOLDER = '/\{\{\s*([a-z_]+)\s*\}\}/';

    /**
     * @return list<string> placeholder names used in the text
     */
    public static function placeholders(string $text): array
    {
        preg_match_all(self::PLACEHOLDER, $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * True when braces remain that are not a well-formed placeholder.
     */
    public static function hasMalformedBraces(string $text): bool
    {
        $rest = (string) preg_replace(self::PLACEHOLDER, '', $text);

        return str_contains($rest, '{{') || str_contains($rest, '}}');
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function subject(string $subject, array $values): string
    {
        return trim(self::replace($subject, $values, false), " \t—-");
    }

    /**
     * Renders the body line by line. A line that is only a link placeholder becomes an action; a line with a
     * placeholder that has no value is dropped.
     *
     * @param  array<string, string|null>  $values
     * @param  bool  $markdown  escape values for the Markdown email layout
     * @return list<array{type: 'line'|'action', text: string, url: string|null}>
     */
    public static function body(string $body, array $values, bool $markdown): array
    {
        $parts = [];
        $links = TemplateKey::linkLabels();

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $names = self::placeholders($line);

            foreach ($names as $name) {
                if (trim((string) ($values[$name] ?? '')) === '') {
                    continue 2;
                }
            }

            if (count($names) === 1 && isset($links[$names[0]]) && (string) preg_replace(self::PLACEHOLDER, '', $line) === '') {
                $parts[] = ['type' => 'action', 'text' => $links[$names[0]], 'url' => (string) $values[$names[0]]];

                continue;
            }

            $parts[] = ['type' => 'line', 'text' => self::replace($line, $values, $markdown), 'url' => null];
        }

        return $parts;
    }

    /**
     * Stops text becoming Markdown links or formatting.
     */
    public static function escape(string $value): string
    {
        return (string) preg_replace('/([\\\\`*_\[\]])/', '\\\\$1', $value);
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private static function replace(string $text, array $values, bool $markdown): string
    {
        return (string) preg_replace_callback(
            self::PLACEHOLDER,
            static function (array $match) use ($values, $markdown): string {
                $value = (string) ($values[$match[1]] ?? '');

                // Values can come from public forms: they must not turn into links or formatting. Links we build
                // ourselves are left alone.
                if (! $markdown || isset(TemplateKey::linkLabels()[$match[1]])) {
                    return $value;
                }

                return self::escape($value);
            },
            $text,
        );
    }
}
