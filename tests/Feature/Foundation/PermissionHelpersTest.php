<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;

test('actingAsUserWithPermission grants exact permission and authenticates via sanctum', function (): void {
    $user = actingAsUserWithPermission('programmes.create');

    expect(Gate::forUser($user)->allows('programmes.create'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('programmes.delete'))->toBeFalse();
});

test('actingAsSuperAdmin authenticates super-admin bypassing all abilities', function (): void {
    $superAdmin = actingAsSuperAdmin();

    expect($superAdmin->hasRole('super-admin'))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('anything.at.all'))->toBeTrue();
});
