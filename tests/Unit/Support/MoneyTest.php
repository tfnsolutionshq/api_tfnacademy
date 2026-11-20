<?php

declare(strict_types=1);

use App\Support\Money;

test('money stores integer kobo and formats in NGN', function (): void {
    $fee = Money::fromNaira(150_000);

    expect($fee->kobo())->toBe(15_000_000)
        ->and($fee->currency())->toBe('NGN')
        ->and($fee->format())->toBe('NGN 150,000')
        ->and($fee->toArray())->toBe([
            'amount_kobo' => 15_000_000,
            'amount' => 'NGN 150,000',
            'currency' => 'NGN',
        ]);
});

test('money formats fractional kobo without float arithmetic', function (): void {
    $money = Money::fromKobo(123_456);

    expect($money->format())->toBe('NGN 1,234.56');
});

test('money computes percentage and flat discounts accurately', function (): void {
    $fee = Money::fromKobo(15_000_000);

    expect($fee->percentage(10)->kobo())->toBe(1_500_000)
        ->and($fee->applyPercentDiscount(15)->kobo())->toBe(12_750_000)
        ->and($fee->applyFlatDiscount(Money::fromNaira(5_000))->kobo())->toBe(14_500_000)
        ->and($fee->applyFlatDiscount(Money::fromNaira(200_000))->kobo())->toBe(0);
});

test('money rounds half-up on percentage kobo calculations', function (): void {
    $fee = Money::fromKobo(101);

    // 101 * 50% = 50.5 -> rounds to 51
    expect($fee->percentage(50)->kobo())->toBe(51);
});

test('money rejects negative amounts', function (): void {
    expect(fn (): Money => Money::fromKobo(-1))
        ->toThrow(InvalidArgumentException::class);
});
