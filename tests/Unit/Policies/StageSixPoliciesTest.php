<?php

declare(strict_types=1);

use App\Models\HubBooking;
use App\Models\HubPrice;
use App\Models\HubSpace;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('stage 6 hub policies enforce granular permissions and allow super-admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $space = HubSpace::factory()->create();
    $price = HubPrice::factory()->create(['space_id' => $space->id]);
    $booking = HubBooking::factory()->create(['space_id' => $space->id]);

    $plainUser = User::factory()->create();

    $hubManager = User::factory()->create();
    $hubManager->assignRole('hub-manager');

    $support = User::factory()->create();
    $support->assignRole('support');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    expect(Gate::forUser($plainUser)->allows('manage', HubSpace::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('manage', HubPrice::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', HubBooking::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('confirm', $booking))->toBeFalse()
        ->and(Gate::forUser($support)->allows('viewAny', HubBooking::class))->toBeFalse()
        ->and(Gate::forUser($hubManager)->allows('manage', HubSpace::class))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('update', $space))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('manage', HubPrice::class))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('update', $price))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('viewAny', HubBooking::class))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('view', $booking))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('confirm', $booking))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('cancel', $booking))->toBeTrue()
        ->and(Gate::forUser($hubManager)->allows('export', HubBooking::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('manage', HubSpace::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('confirm', $booking))->toBeTrue();
});
