<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates international/generic phone numbers (at least 8 digits).
 */
final class GenericPhone implements ValidationRule
{
    private const PATTERN = '/^\+?\d[\d\s-]{7,16}$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Enter a valid phone number with at least 8 digits.');

            return;
        }

        $trimmed = trim($value);
        $digitsOnly = preg_replace('/\D+/', '', $trimmed) ?? '';

        if (preg_match(self::PATTERN, $trimmed) !== 1 || strlen($digitsOnly) < 8) {
            $fail('Enter a valid phone number with at least 8 digits.');
        }
    }
}
