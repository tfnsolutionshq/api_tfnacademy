<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Immutable integer-kobo monetary value object (NGN).
 */
final readonly class Money
{
    public function __construct(
        private int $kobo,
        private string $currency = 'NGN',
    ) {
        if ($this->kobo < 0) {
            throw new InvalidArgumentException('Money amount in kobo cannot be negative.');
        }
    }

    public static function fromKobo(int $kobo, string $currency = 'NGN'): self
    {
        return new self($kobo, $currency);
    }

    public static function fromNaira(int $naira, string $currency = 'NGN'): self
    {
        return new self($naira * 100, $currency);
    }

    /**
     * Decimal-safe naira to kobo conversion for the admin API (frontend sends naira).
     * Accepts whole numbers, numeric strings and floats with at most 2 decimals; never multiplies floats.
     *
     * @throws InvalidArgumentException when the value is not a non-negative amount with at most 2 decimals
     */
    public static function fromNairaString(string|int|float $value, string $currency = 'NGN'): self
    {
        if (is_int($value)) {
            $text = (string) $value;
        } elseif (is_float($value)) {
            if (! is_finite($value)) {
                throw new InvalidArgumentException('Amount must be a finite number.');
            }
            $text = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        } else {
            $text = trim($value);
        }

        if (preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $text, $matches) !== 1) {
            throw new InvalidArgumentException('Amount must be a non-negative number in naira with at most 2 decimal places.');
        }

        $fraction = str_pad($matches[2] ?? '', 2, '0');

        return new self(((int) $matches[1]) * 100 + (int) $fraction, $currency);
    }

    public static function tryFromNairaString(mixed $value, string $currency = 'NGN'): ?self
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        try {
            return self::fromNairaString($value, $currency);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Naira value as a fixed 2-decimal string (e.g. "150000.00") without float arithmetic.
     */
    public function nairaString(): string
    {
        return sprintf('%d.%02d', intdiv($this->kobo, 100), $this->kobo % 100);
    }

    public function kobo(): int
    {
        return $this->kobo;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function percentage(int $percent): self
    {
        if ($percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('Percentage must be between 0 and 100.');
        }

        $amount = intdiv(($this->kobo * $percent) + 50, 100);

        return new self($amount, $this->currency);
    }

    public function applyPercentDiscount(int $percent): self
    {
        $discount = $this->percentage($percent);

        return $this->subtractCapped($discount);
    }

    public function applyFlatDiscount(self $discount): self
    {
        return $this->subtractCapped($discount);
    }

    public function subtractCapped(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(max(0, $this->kobo - $other->kobo), $this->currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->kobo + $other->kobo, $this->currency);
    }

    public function multiply(int $factor): self
    {
        if ($factor < 0) {
            throw new InvalidArgumentException('Multiplication factor cannot be negative.');
        }

        return new self($this->kobo * $factor, $this->currency);
    }

    public function format(): string
    {
        $naira = intdiv($this->kobo, 100);
        $remainderKobo = $this->kobo % 100;
        $formattedNaira = number_format($naira, 0, '.', ',');

        if ($remainderKobo === 0) {
            return sprintf('%s %s', $this->currency, $formattedNaira);
        }

        return sprintf('%s %s.%02d', $this->currency, $formattedNaira, $remainderKobo);
    }

    /**
     * @return array{amount_kobo: int, amount: string, currency: string}
     */
    public function toArray(): array
    {
        return [
            'amount_kobo' => $this->kobo,
            'amount' => $this->format(),
            'currency' => $this->currency,
        ];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException('Cannot combine Money values with different currencies.');
        }
    }
}
