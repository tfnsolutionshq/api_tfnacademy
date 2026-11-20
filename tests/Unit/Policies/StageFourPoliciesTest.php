<?php

declare(strict_types=1);

use App\Models\CareerApplication;
use App\Models\ConsultationRequest;
use App\Models\ContactMessage;
use App\Models\CorporateRequest;
use App\Models\KidsRegistration;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('stage 4 policies enforce granular permissions and allow super-admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $kids = KidsRegistration::factory()->create();
    $contact = ContactMessage::factory()->create();
    $corporate = CorporateRequest::factory()->create();
    $consultation = ConsultationRequest::factory()->create();
    $career = CareerApplication::factory()->create();

    $plainUser = User::factory()->create();
    $admissions = User::factory()->create();
    $admissions->assignRole('admissions-officer');
    $bd = User::factory()->create();
    $bd->assignRole('business-development');
    $hr = User::factory()->create();
    $hr->assignRole('hr-manager');
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    expect(Gate::forUser($plainUser)->allows('viewAny', KidsRegistration::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', ContactMessage::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', CorporateRequest::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', ConsultationRequest::class))->toBeFalse()
        ->and(Gate::forUser($plainUser)->allows('viewAny', CareerApplication::class))->toBeFalse()
        ->and(Gate::forUser($admissions)->allows('view', $kids))->toBeTrue()
        ->and(Gate::forUser($admissions)->allows('update', $kids))->toBeTrue()
        ->and(Gate::forUser($admissions)->allows('reply', $contact))->toBeTrue()
        ->and(Gate::forUser($admissions)->allows('delete', $contact))->toBeFalse()
        ->and(Gate::forUser($admissions)->allows('view', $corporate))->toBeFalse()
        ->and(Gate::forUser($bd)->allows('assign', $corporate))->toBeTrue()
        ->and(Gate::forUser($bd)->allows('assign', $consultation))->toBeTrue()
        ->and(Gate::forUser($bd)->allows('view', $career))->toBeFalse()
        ->and(Gate::forUser($hr)->allows('view', $career))->toBeTrue()
        ->and(Gate::forUser($hr)->allows('update', $career))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('delete', $contact))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('export', CorporateRequest::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('export', ConsultationRequest::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('export', CareerApplication::class))->toBeTrue();
});
