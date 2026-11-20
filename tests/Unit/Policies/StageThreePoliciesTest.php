<?php

declare(strict_types=1);

use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('stage 3 policies enforce granular permissions and allow super-admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $payment = Payment::factory()->create();
    $promo = PromoCode::factory()->create();

    $plainUser = User::factory()->create();

    $finance = User::factory()->create();
    $finance->assignRole('finance-officer');

    $admissions = User::factory()->create();
    $admissions->assignRole('admissions-officer');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    expect(Gate::forUser($plainUser)->allows('viewAny', Payment::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('confirmTransfer', $payment))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('create', PromoCode::class))->toBeFalse()
        ->and(Gate::forUser($admissions)->allows('confirmTransfer', $payment))->toBeFalse()
        ->and(Gate::forUser($finance)->allows('viewAny', Payment::class))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('view', $payment))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('confirmTransfer', $payment))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('refund', $payment))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('viewReceipt', $payment))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('viewAny', PromoCode::class))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('create', PromoCode::class))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('update', $promo))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('delete', $promo))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('confirmTransfer', $payment))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('delete', $promo))->toBeTrue();
});
