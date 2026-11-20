<?php

declare(strict_types=1);

use App\Models\Cohort;
use App\Models\Programme;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('stage 1 policies enforce granular permissions and allow super-admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $programme = Programme::factory()->create();
    $cohort = Cohort::factory()->create(['programme_id' => $programme->id]);
    $setting = Setting::factory()->create();

    $plainUser = User::factory()->create();
    $contentManager = User::factory()->create();
    $contentManager->assignRole('content-manager');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    expect(Gate::forUser($plainUser)->allows('viewAny', Programme::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('publish', $programme))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('manageSeats', $cohort))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('update', $setting))->toBeFalse()
        ->and(Gate::forUser($contentManager)->allows('viewAny', Programme::class))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('publish', $programme))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('manageSeats', $cohort))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('manageSeats', $cohort))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('update', $setting))->toBeTrue();
});
