<?php

declare(strict_types=1);

use App\Models\Application;
use App\Models\Scholarship;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('stage 2 policies enforce granular permissions and allow super-admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $scholarship = Scholarship::factory()->create();
    $application = Application::factory()->scholarship($scholarship)->create();

    $plainUser = User::factory()->create();

    $admissions = User::factory()->create();
    $admissions->assignRole('admissions-officer');

    $support = User::factory()->create();
    $support->assignRole('support');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    expect(Gate::forUser($plainUser)->allows('viewAny', Scholarship::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', Application::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('decideScholarship', $application))->toBeFalse()
        ->and(Gate::forUser($admissions)->allows('viewAny', Application::class))->toBeTrue()
        ->and(Gate::forUser($admissions)->allows('changeStatus', $application))->toBeTrue()
        ->and(Gate::forUser($admissions)->allows('reviewScholarship', $application))->toBeTrue()
        ->and(Gate::forUser($admissions)->allows('decideScholarship', $application))->toBeFalse()
        ->and(Gate::forUser($support)->allows('view', $application))->toBeTrue()
        ->and(Gate::forUser($support)->allows('changeStatus', $application))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('update', $scholarship))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('decideScholarship', $application))->toBeTrue();
});
