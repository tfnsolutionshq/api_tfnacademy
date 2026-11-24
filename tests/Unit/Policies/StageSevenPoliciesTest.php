<?php

declare(strict_types=1);

use App\Models\MediaAsset;
use App\Models\SiteSlot;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('stage 7 media and site slot policies enforce granular permissions and allow super-admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $asset = MediaAsset::factory()->create();
    $slot = SiteSlot::factory()->create();

    $plainUser = User::factory()->create();

    $contentManager = User::factory()->create();
    $contentManager->assignRole('content-manager');

    $support = User::factory()->create();
    $support->assignRole('support');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    expect(Gate::forUser($plainUser)->allows('viewAny', MediaAsset::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('update', $slot))->toBeFalse()
        ->and(Gate::forUser($support)->allows('viewAny', MediaAsset::class))->toBeFalse()
        ->and(Gate::forUser($contentManager)->allows('viewAny', MediaAsset::class))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('create', MediaAsset::class))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('delete', $asset))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('viewAny', SiteSlot::class))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('update', $slot))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('delete', $asset))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('update', $slot))->toBeTrue();
});
