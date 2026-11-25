<?php

declare(strict_types=1);

use App\Rules\NairaAmount;
use App\Support\Money;

test('naira amounts convert to integer kobo without float error', function (string|int|float $input, int $kobo): void {
    expect(Money::fromNairaString($input)->kobo())->toBe($kobo);
})->with([
    'whole number string' => ['150000', 15_000_000],
    'int' => [5000, 500_000],
    'one decimal' => ['5000.5', 500_050],
    'two decimals' => ['19.99', 1_999],
    'float 19.99' => [19.99, 1_999],
    'float 0.1' => [0.1, 10],
    'float 0.29 (classic float trap)' => [0.29, 29],
    'float 1.1' => [1.1, 110],
    'zero' => ['0', 0],
    'padded' => [' 20.05 ', 2_005],
    'large' => ['999999999999.99', 99_999_999_999_999],
]);

test('invalid naira amounts are rejected', function (string|int|float $input): void {
    expect(fn () => Money::fromNairaString($input))->toThrow(InvalidArgumentException::class);
})->with([
    'three decimals' => ['1.005'],
    'float with three decimals' => [1.005],
    'negative' => ['-5'],
    'negative float' => [-0.5],
    'text' => ['abc'],
    'empty' => [''],
    'comma thousands' => ['1,000'],
    'scientific' => ['1e3'],
    'too many digits' => ['1234567890123'],
    'infinite' => [INF],
    'nan' => [NAN],
]);

test('naira string output is a fixed two-decimal string', function (): void {
    expect(Money::fromKobo(15_000_000)->nairaString())->toBe('150000.00')
        ->and(Money::fromKobo(5)->nairaString())->toBe('0.05')
        ->and(Money::fromKobo(1_999)->nairaString())->toBe('19.99')
        ->and(Money::fromKobo(0)->nairaString())->toBe('0.00');
});

test('round trip naira -> kobo -> naira is lossless', function (string $naira): void {
    expect(Money::fromNairaString($naira)->nairaString())->toBe($naira);
})->with(['150000.00', '0.01', '19.99', '5000.50', '123456.78']);

test('tryFromNairaString returns null for non scalar or invalid input', function (): void {
    expect(Money::tryFromNairaString(null))->toBeNull()
        ->and(Money::tryFromNairaString([]))->toBeNull()
        ->and(Money::tryFromNairaString('x'))->toBeNull()
        ->and(Money::tryFromNairaString('10.50')?->kobo())->toBe(1_050);
});

test('the NairaAmount rule validates format and optional bounds', function (): void {
    $errors = [];
    $fail = static function (string $message) use (&$errors): void {
        $errors[] = $message;
    };

    (new NairaAmount)->validate('amount', '5000.50', $fail);
    expect($errors)->toBe([]);

    (new NairaAmount)->validate('amount', '5000.505', $fail);
    expect($errors)->toHaveCount(1);

    $errors = [];
    (new NairaAmount(minNaira: 100))->validate('amount', '50', $fail);
    (new NairaAmount(maxNaira: 100))->validate('amount', '150', $fail);
    (new NairaAmount(minNaira: 100, maxNaira: 200))->validate('amount', '150', $fail);
    expect($errors)->toHaveCount(2);
});
