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
