<?php

declare(strict_types=1);

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CareerRole;
use App\Models\Certificate;
use App\Models\TalentProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('stage 5 policies enforce granular permissions, consent before talent publish, and allow super-admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $talentWithConsent = TalentProfile::factory()->create();
    $talentWithoutConsent = TalentProfile::factory()->withoutConsent()->create();
    $certificate = Certificate::factory()->create();
    $category = BlogCategory::factory()->create();
    $post = BlogPost::factory()->create(['category_id' => $category->id]);
    $role = CareerRole::factory()->create();

    $plainUser = User::factory()->create();

    $contentManager = User::factory()->create();
    $contentManager->assignRole('content-manager');

    $bd = User::factory()->create();
    $bd->assignRole('business-development');

    $hr = User::factory()->create();
    $hr->assignRole('hr-manager');

    $instructor = User::factory()->create();
    $instructor->assignRole('instructor');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    expect(Gate::forUser($plainUser)->allows('viewAny', TalentProfile::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', Certificate::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', BlogPost::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', CareerRole::class))->toBeFalse()
        ->and(Gate::forUser($contentManager)->allows('publish', $post))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('create', $category))->toBeTrue()
        // Stage 9: content-manager runs the whole website area, talent publishing included (consent still required).
        ->and(Gate::forUser($contentManager)->allows('publish', $talentWithConsent))->toBeTrue()
        ->and(Gate::forUser($contentManager)->allows('publish', $talentWithoutConsent))->toBeFalse()
        ->and(Gate::forUser($bd)->allows('publish', $talentWithConsent))->toBeTrue()
        ->and(Gate::forUser($bd)->allows('publish', $talentWithoutConsent))->toBeFalse()
        ->and(Gate::forUser($hr)->allows('create', CareerRole::class))->toBeTrue()
        ->and(Gate::forUser($instructor)->allows('view', $certificate))->toBeTrue()
        ->and(Gate::forUser($instructor)->allows('revoke', $certificate))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('revoke', $certificate))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('publish', $talentWithConsent))->toBeTrue();
});
