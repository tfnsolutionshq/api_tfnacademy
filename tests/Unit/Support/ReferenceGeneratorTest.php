<?php

declare(strict_types=1);

use App\Support\ReferenceGenerator;

test('reference generator creates prefixed zero-padded codes and retries on collision', function (): void {
    $attempts = 0;

    $code = ReferenceGenerator::generate('tfn', function (string $candidate) use (&$attempts): bool {
        $attempts++;

        return $attempts < 3;
    });

    expect($attempts)->toBe(3)
        ->and($code)->toMatch('/^TFN-\d{5}$/');
});

test('reference generator throws when unique code cannot be found', function (): void {
    expect(fn (): string => ReferenceGenerator::generate('SCH', fn (): bool => true, 5, 3))
        ->toThrow(RuntimeException::class);
});
