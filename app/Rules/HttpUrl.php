<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A web link a person typed in: `http` or `https` only, a host, no credentials in it, no spaces or control characters.
 * Rejects `javascript:`, `data:`, `file:`, `ftp:` and anything else that is not a plain web address.
 */
final class HttpUrl implements ValidationRule
{
    public const MAX_LENGTH = 2048;

    public static function passes(mixed $value): bool
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_LENGTH) {
            return false;
        }

        if (preg_match('/[\x00-\x20\x7F]/', $value) === 1) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            return false;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        return ! isset($parts['user']) && ! isset($parts['pass']);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::passes($value)) {
            $fail('Enter a full web link that starts with http:// or https://.');
        }
    }
}
