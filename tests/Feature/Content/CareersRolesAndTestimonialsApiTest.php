<?php

declare(strict_types=1);

use App\Models\CareerApplication;
use App\Models\CareerRole;
use App\Models\ConsultationRequest;
use App\Models\Programme;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use Database\Seeders\CareerRoleSeeder;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\TalentProfileSeeder;
use Database\Seeders\TestimonialSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed([
        LookupOptionSeeder::class,
        ProgrammeSeeder::class,
        CareerRoleSeeder::class,
        TestimonialSeeder::class,
        TalentProfileSeeder::class,
    ]);
});

test('careers roles endpoint returns open roles only, filters by department, and hides closed roles', function (): void {
    $closedRole = CareerRole::factory()->closed()->create([
        'code' => 'r99',
        'title' => 'Closed Legacy Role',
        'department' => 'Teaching',
    ]);

    $response = $this->getJson('/api/v1/careers/roles');
    $response->assertOk()->assertJsonCount(7, 'data');

    $codes = collect($response->json('data'))->pluck('code')->all();
    expect($codes)->not->toContain($closedRole->code);

    $this->getJson('/api/v1/careers/roles?department=teaching')
        ->assertOk()
        ->assertJsonCount(3, 'data');

    $this->getJson('/api/v1/careers/roles?filter[department]=Hub')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'r5');

    $this->getJson('/api/v1/careers/roles/r1')
        ->assertOk()
        ->assertJsonPath('data.code', 'r1')
        ->assertJsonPath('data.department', 'Teaching')
        ->assertJsonPath('data.status', 'open');

    $this->getJson('/api/v1/careers/roles/r99')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->getJson('/api/v1/careers/roles/unknown-code')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');
});

test('testimonials endpoint returns only published testimonials in sort order', function (): void {
    $programme = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $unpublished = Testimonial::factory()->unpublished()->create([
        'student_name' => 'Hidden Student',
        'programme_id' => $programme->id,
    ]);

    $response = $this->getJson('/api/v1/testimonials');

    $response->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonPath('data.0.student_name', 'Chiamaka Obi')
        ->assertJsonPath('data.0.programme_slug', 'frontend')
        ->assertJsonPath('data.0.programme_label', 'Frontend Development');

    $names = collect($response->json('data'))->pluck('student_name')->all();
    expect($names)->not->toContain($unpublished->student_name);
});

test('consultation request links talent_profile_id fk and career application links career_role_id fk when present', function (): void {
    Notification::fake();

    $talent = TalentProfile::query()->where('code', 't1')->firstOrFail();

    $consultResponse = $this->postJson('/api/v1/consultations', [
        'name' => 'Ngozi Nwosu',
        'company' => 'Awka Commerce Ltd',
        'email' => 'ngozi@example.com',
        'phone' => '+2348037778888',
        'need' => 'Frontend Development',
        'engagement_type' => 'Full-time hire',
        'budget_range' => 'NGN 300,000 to 700,000',
        'message' => 'We would like to interview Chiamaka for a frontend developer role.',
        'talent_code' => 't1',
        'consent' => true,
    ])->assertCreated();

    $consultation = ConsultationRequest::query()
        ->where('reference', $consultResponse->json('data.reference'))
        ->firstOrFail();

    expect($consultation->talent_profile_id)->toBe($talent->id)
        ->and($consultation->talentProfile?->code)->toBe('t1');

    $role = CareerRole::query()->where('code', 'r1')->firstOrFail();

    $careerResponse = $this->postJson('/api/v1/careers/applications', [
        'role_code' => 'r1',
        'name' => 'Tunde Adeyemi',
        'email' => 'tunde@example.com',
        'phone' => '+2348034445555',
        'message' => 'I have 5 years of experience teaching web development.',
        'consent' => true,
    ])->assertCreated();

    $careerApp = CareerApplication::query()
        ->where('reference', $careerResponse->json('data.reference'))
        ->firstOrFail();

    expect($careerApp->career_role_id)->toBe($role->id)
        ->and($careerApp->careerRole?->code)->toBe('r1');

    $generalResponse = $this->postJson('/api/v1/careers/applications', [
        'role_code' => 'general',
        'name' => 'Adaeze Okafor',
        'email' => 'adaeze@example.com',
        'phone' => '+2348034446666',
        'message' => 'I would love to join TFN Academy in any teaching capacity.',
        'consent' => true,
    ])->assertCreated();

    $generalApp = CareerApplication::query()
        ->where('reference', $generalResponse->json('data.reference'))
        ->firstOrFail();

    expect($generalApp->career_role_id)->toBeNull();
});
