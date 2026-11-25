<?php

declare(strict_types=1);

use Database\Seeders\HubSeeder;
use Database\Seeders\KidsAndCorporateSeeder;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\ScholarshipSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
 * Pins what the live front end receives from every public form, plus the spam protection on each.
 */

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        LookupOptionSeeder::class,
        ProgrammeSeeder::class,
        ScholarshipSeeder::class,
        KidsAndCorporateSeeder::class,
        HubSeeder::class,
    ]);
    Notification::fake();
    Storage::fake('local');
    $this->travelTo('2026-11-02 09:00:00');
});

/**
 * @return array{string, array<string, mixed>}
 */
function publicForm(string $name): array
{
    $application = [
        'type' => 'paid',
        'programme_slug' => 'frontend',
        'starting_point' => 'Beginner',
        'name' => 'Adaeze Okafor',
        'gender' => 'Female',
        'dob' => '2000-05-15',
        'email' => 'adaeze@example.com',
        'phone' => '08031234567',
        'state' => 'Anambra',
        'address' => '12 Aroma Junction, Awka',
        'education_level' => 'University graduate',
        'current_status' => 'Working full-time',
        'environment' => 'inperson',
        'consent' => true,
    ];

    return match ($name) {
        'application' => ['/api/v1/applications', $application],
        'scholarship' => ['/api/v1/applications', [
            ...$application,
            'type' => 'scholarship',
            'scholarship_code' => 'community',
            'motivation' => 'I want to build practical software skills to serve small businesses across Anambra State.',
            'supporting_info' => 'I co-organized two community digital literacy bootcamps in Awka last year.',
        ]],
        'kids' => ['/api/v1/kids/registrations', [
            'parent_name' => 'Ngozi Okeke',
            'child_first_name' => 'Chidi',
            'email' => 'ngozi@example.com',
            'phone' => '08031234567',
            'age_group' => 'Kids (7 to 12)',
            'programme' => 'Young Coders',
            'consent' => true,
        ]],
        'contact' => ['/api/v1/contact', [
            'name' => 'Amaka Obi',
            'email' => 'amaka@example.com',
            'topic' => 'Choosing a programme',
            'message' => 'Could you help me compare two programmes please?',
        ]],
        'proposal' => ['/api/v1/corporate/requests', [
            'organisation' => 'Anambra Microfinance Bank',
            'industry' => 'Banking and Finance',
            'team_size' => '25-40',
            'training_areas' => ['Cybersecurity Awareness'],
            'delivery_preference' => 'either',
            'contact_name' => 'Ikechukwu Eze',
            'email' => 'ike@example.com',
            'phone' => '+234 809 555 1234',
            'message' => 'We would like a tailored four-week bootcamp for staff.',
        ]],
        'consultation' => ['/api/v1/consultations', [
            'name' => 'Ngozi Nwosu',
            'company' => 'Awka Commerce Ltd',
            'email' => 'nwosu@example.com',
            'phone' => '+44 20 7946 0958',
            'need' => 'Frontend Development',
            'engagement_type' => 'Full-time hire',
            'budget_range' => 'NGN 300,000 to 700,000',
            'message' => 'We need a React developer to join our product team.',
        ]],
        'career' => ['/api/v1/careers/applications', [
            'role_code' => 'general',
            'name' => 'Emeka Obi',
            'email' => 'emeka@example.com',
            'phone' => '08031234567',
            'message' => 'I would love to join the teaching team.',
        ]],
        'hub' => ['/api/v1/hub/bookings', [
            'space' => 'training',
            'plan' => 'hourly',
            'units' => 2,
            'guests' => 15,
            'start_date' => '2026-11-20',
            'start_time' => '10:00',
            'name' => 'Ifeoma Okafor',
            'email' => 'ifeoma@example.com',
            'phone' => '08035550199',
            'notes' => 'Need a projector.',
        ]],
    };
}

dataset('public forms', [
    'application' => ['application', ['id', 'reference', 'status_token', 'type', 'status', 'programme', 'cohort', 'starting_point', 'environment', 'consent_at', 'consent_version', 'submitted_at']],
    'scholarship' => ['scholarship', ['id', 'reference', 'status_token', 'type', 'status', 'programme', 'cohort', 'starting_point', 'environment', 'consent_at', 'consent_version', 'submitted_at', 'scholarship']],
    'kids' => ['kids', ['id', 'reference', 'status', 'age_group', 'programme', 'consent_version', 'consented_at', 'created_at']],
    'contact' => ['contact', ['id', 'reference', 'status', 'topic', 'created_at']],
    'proposal' => ['proposal', ['id', 'reference', 'status', 'organisation', 'training_areas', 'delivery_preference', 'created_at']],
    'consultation' => ['consultation', ['id', 'reference', 'status', 'need', 'engagement_type', 'budget_range', 'created_at']],
    'career' => ['career', ['id', 'reference', 'status', 'role_code', 'has_cv', 'created_at']],
    'hub' => ['hub', ['id', 'reference', 'status', 'space', 'plan', 'units', 'guests', 'seats', 'start_date', 'start_time', 'end_date', 'end_time', 'unit_price_kobo', 'unit_price', 'total_kobo', 'total', 'currency', 'notes', 'created_at']],
]);

test('the live response contract is unchanged', function (string $form, array $keys): void {
    [$url, $payload] = publicForm($form);

    $response = $this->postJson($url, $payload)->assertCreated();

    expect(array_keys($response->json()))->toBe(['data'])
        ->and(array_keys($response->json('data')))->toBe($keys)
        ->and($response->json('data.status'))->toBe(match ($form) {
            'application', 'scholarship' => 'submitted',
            'hub' => 'requested',
            default => 'new',
        });
})->with('public forms');

test('every public form is rate limited to five a minute', function (string $form): void {
    [$url] = publicForm($form);

    foreach (range(1, 5) as $ignored) {
        $this->postJson($url, [])->assertUnprocessable();
    }

    $this->postJson($url, [])->assertTooManyRequests();
})->with(['application', 'kids', 'contact', 'proposal', 'consultation', 'career', 'hub']);

test('every public form rejects a filled honeypot', function (string $form): void {
    [$url, $payload] = publicForm($form);

    $this->postJson($url, [...$payload, 'website' => 'https://spam.example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['website']);
})->with(['application', 'kids', 'contact', 'proposal', 'consultation', 'career', 'hub']);
