<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates email structure (name@domain.tld with TLD of at least 2 characters).
 */
final class EmailAddress implements ValidationRule
{
    private const PATTERN = '/^[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}$/i';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Enter an email address like name@example.com.');

            return;
        }

        $trimmed = trim($value);

        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false || preg_match(self::PATTERN, $trimmed) !== 1) {
            $fail('Enter an email address like name@example.com.');
        }
    }
}
