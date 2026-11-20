<?php

declare(strict_types=1);

namespace App\Rules;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * Validates date of birth is a real past/today date with age between 0 and 100 inclusive.
 */
final class DateOfBirth implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            $fail('Enter a valid date of birth.');

            return;
        }

        $parsed = self::parse($value);
        if ($parsed === null) {
            $fail('Enter a valid date of birth.');

            return;
        }

        $today = CarbonImmutable::now('UTC')->startOfDay();
        if ($parsed->isAfter($today)) {
            $fail('Date of birth cannot be in the future.');

            return;
        }

        $age = (int) $parsed->diffInYears($today);
        if ($age < 0 || $age > 100) {
            $fail('Age must be between 0 and 100 years.');
        }
    }

    public static function age(string $dob, ?CarbonInterface $asOf = null): ?int
    {
        $parsed = self::parse($dob);
        if ($parsed === null) {
            return null;
        }

        $reference = ($asOf?->toImmutable() ?? CarbonImmutable::now('UTC'))->startOfDay();
        if ($parsed->isAfter($reference)) {
            return null;
        }

        return (int) $parsed->diffInYears($reference);
    }

    public static function isMinor(string $dob, ?CarbonInterface $asOf = null): bool
    {
        $age = self::age($dob, $asOf);

        return $age !== null && $age < 18;
    }

    private static function parse(string $value): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', trim($value), 'UTC');

            if ($date === null || $date->format('Y-m-d') !== trim($value)) {
                return null;
            }

            return $date->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}
