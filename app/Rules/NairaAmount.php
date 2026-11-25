<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates an amount sent by the admin frontend in NAIRA (max 2 decimals, non-negative).
 * Conversion to kobo happens via {@see Money::fromNairaString()}.
 */
final class NairaAmount implements ValidationRule
{
    public function __construct(
        private readonly ?int $minNaira = null,
        private readonly ?int $maxNaira = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $money = Money::tryFromNairaString($value);

        if ($money === null) {
            $fail('Enter an amount in naira with at most 2 decimal places, like 5000 or 5000.50.');

            return;
        }

        if ($this->minNaira !== null && $money->kobo() < $this->minNaira * 100) {
            $fail("The amount must be at least {$this->minNaira} naira.");
        }

        if ($this->maxNaira !== null && $money->kobo() > $this->maxNaira * 100) {
            $fail("The amount may not be greater than {$this->maxNaira} naira.");
        }
    }
}
