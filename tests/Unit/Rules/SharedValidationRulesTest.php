<?php

declare(strict_types=1);

use App\Rules\DateOfBirth;
use App\Rules\EmailAddress;
use App\Rules\FullName;
use App\Rules\GenericPhone;
use App\Rules\NigerianPhone;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

function validateRule(ValidationRule $rule, mixed $value): ?string
{
    $error = null;
    $rule->validate('field', $value, function (string $message) use (&$error): void {
        $error = $message;
    });

    return $error;
}

test('nigerian phone rule validates and normalizes numbers', function (): void {
    $rule = new NigerianPhone;

    $validNumbers = [
        ['08012345678', '+2348012345678'],
        ['0701-234-5678', '+2347012345678'],
        ['0912 345 6789', '+2349123456789'],
        ['2348123456789', '+2348123456789'],
        ['+234 903 456 7890', '+2349034567890'],
    ];

    foreach ($validNumbers as [$input, $normalized]) {
        expect(validateRule($rule, $input))->toBeNull()
            ->and(NigerianPhone::normalize($input))->toBe($normalized);
    }

    foreach (['06012345678', '08212345678', '0801234567', '+14155552671', 'abc'] as $invalid) {
        expect(validateRule($rule, $invalid))
            ->toBe('Enter a Nigerian number starting with 07, 08 or 09, or +234.');
    }
});

test('generic phone rule validates international numbers with at least 8 digits', function (): void {
    $rule = new GenericPhone;

    expect(validateRule($rule, '+44 20 7946 0958'))->toBeNull()
        ->and(validateRule($rule, '08012345678'))->toBeNull()
        ->and(validateRule($rule, '1234567'))->not->toBeNull()
        ->and(validateRule($rule, 'not-a-phone'))->not->toBeNull();
});

test('full name rule requires at least two words', function (): void {
    $rule = new FullName;

    expect(validateRule($rule, 'Adaeze Okafor'))->toBeNull()
        ->and(validateRule($rule, 'Adaeze'))->not->toBeNull()
        ->and(validateRule($rule, '   '))->not->toBeNull();
});

test('date of birth rule validates bounds and computes age deterministically', function (): void {
    $rule = new DateOfBirth;
    $today = CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC');

    expect(validateRule($rule, '2010-05-15'))->toBeNull()
        ->and(validateRule($rule, '2099-01-01'))->not->toBeNull()
        ->and(validateRule($rule, '1800-01-01'))->not->toBeNull()
        ->and(validateRule($rule, '20-05-2010'))->not->toBeNull()
        ->and(DateOfBirth::age('2010-05-15', $today))->toBe(16)
        ->and(DateOfBirth::isMinor('2010-05-15', $today))->toBeTrue()
        ->and(DateOfBirth::age('2008-11-20', $today))->toBe(18)
        ->and(DateOfBirth::isMinor('2008-11-20', $today))->toBeFalse();
});

test('email address rule enforces domain with tld of at least two characters', function (): void {
    $rule = new EmailAddress;

    expect(validateRule($rule, 'ada@tfnacademy.com'))->toBeNull()
        ->and(validateRule($rule, 'ada@localhost'))
        ->toBe('Enter an email address like name@example.com.')
        ->and(validateRule($rule, 'ada@domain.c'))
        ->toBe('Enter an email address like name@example.com.');
});
