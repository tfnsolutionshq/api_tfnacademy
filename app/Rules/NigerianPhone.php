<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates Nigerian mobile numbers and normalises them to E.164 (+234XXXXXXXXXX).
 */
final class NigerianPhone implements ValidationRule
{
    private const PATTERN = '/^(\+234|234|0)[789][01]\d{8}$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('Enter a Nigerian number starting with 07, 08 or 09, or +234.');
        }
    }

    public static function isValid(string $value): bool
    {
        $stripped = self::stripFormatting($value);

        return preg_match(self::PATTERN, $stripped) === 1;
    }

    public static function normalize(string $value): string
    {
        $stripped = self::stripFormatting($value);

        if (str_starts_with($stripped, '+234')) {
            return $stripped;
        }

        if (str_starts_with($stripped, '234')) {
            return '+'.$stripped;
        }

        if (str_starts_with($stripped, '0')) {
            return '+234'.substr($stripped, 1);
        }

        return $stripped;
    }

    private static function stripFormatting(string $value): string
    {
        return preg_replace('/[\s-]+/', '', trim($value)) ?? '';
    }
}
