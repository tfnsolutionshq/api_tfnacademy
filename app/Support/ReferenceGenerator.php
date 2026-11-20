<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Generates collision-safe human-facing reference codes (e.g. TFN-48213).
 */
final class ReferenceGenerator
{
    /**
     * @param  callable(string): bool  $existsCheck  Returns true when the candidate code already exists.
     */
    public static function generate(
        string $prefix,
        callable $existsCheck,
        int $digits = 5,
        int $maxAttempts = 25,
    ): string {
        if ($prefix === '' || $digits < 1 || $maxAttempts < 1) {
            throw new InvalidArgumentException('Invalid reference generator arguments.');
        }

        $maxNumber = (10 ** $digits) - 1;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $number = str_pad((string) random_int(0, $maxNumber), $digits, '0', STR_PAD_LEFT);
            $candidate = sprintf('%s-%s', strtoupper($prefix), $number);

            if (! $existsCheck($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(sprintf('Unable to generate unique reference code for prefix [%s].', $prefix));
    }
}
