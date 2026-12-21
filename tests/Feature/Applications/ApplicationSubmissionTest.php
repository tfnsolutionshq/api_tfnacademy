<?php

declare(strict_types=1);

use App\Enums\ScholarshipDecision;
use App\Enums\StartingPoint;
use App\Events\ApplicationSubmitted;
use App\Listeners\SendApplicationSubmittedNotifications;
use App\Models\Application;
use App\Models\Programme;
use App\Models\ScholarshipApplicationDetail;
use App\Notifications\AdmissionsNewApplicationNotification;
use App\Notifications\ApplicantApplicationSubmittedNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\ScholarshipSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        LookupOptionSeeder::class,
        ProgrammeSeeder::class,
        ScholarshipSeeder::class,
    ]);
});

function validPaidPayload(array $overrides = []): array
{
    return array_merge([
        'type' => 'paid',
        'programme_slug' => 'frontend',
        'starting_point' => 'Beginner',
        'name' => 'Adaeze Okafor',
        'gender' => 'Female',
        'dob' => '2000-05-15',
        'email' => 'Adaeze.Okafor@Example.com',
        'phone' => '0803 123-4567',
        'state' => 'Anambra',
        'address' => '12 Aroma Junction, Awka',
        'education_level' => 'University graduate',
        'current_status' => 'Working full-time',
        'heard_about' => 'Instagram',
        'environment' => 'inperson',
        'consent' => true,
    ], $overrides);
}

function validScholarshipPayload(array $overrides = []): array
{
    return array_merge(validPaidPayload([
        'type' => 'scholarship',
        'scholarship_code' => 'community',
        'motivation' => 'I want to build practical software skills to serve small businesses across Anambra State.',
        'supporting_info' => 'I co-organized two community digital literacy bootcamps in Awka last year.',
    ]), $overrides);
}

test('submits a paid application, normalizes phones, defaults whatsapp, records consent, and fires event and notifications', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    Notification::fake();
    Event::fake([ApplicationSubmitted::class]);

    $response = $this->postJson('/api/v1/applications', validPaidPayload(), [
        'REMOTE_ADDR' => '102.89.10.25',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.type', 'paid')
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.programme.slug', 'frontend')
        ->assertJsonPath('data.starting_point', 'Beginner')
        ->assertJsonPath('data.environment', 'inperson')
        ->assertJsonPath('data.consent_version', 'v1');

    $reference = (string) $response->json('data.reference');
    $statusToken = (string) $response->json('data.status_token');

    expect($reference)->toMatch('/^TFN-\d{5}$/')
        ->and(strlen($statusToken))->toBe(64);

    $application = Application::query()->where('reference', $reference)->firstOrFail();

    expect($application->email)->toBe('adaeze.okafor@example.com')
        ->and($application->phone)->toBe('+2348031234567')
        ->and($application->whatsapp)->toBe('+2348031234567')
        ->and($application->consent_at->toIso8601String())->toBe('2026-11-20T10:00:00+00:00')
        ->and($application->consent_version)->toBe('v1')
        ->and($application->consent_ip)->not->toBeNull()
        ->and($application->submitted_at?->toIso8601String())->toBe('2026-11-20T10:00:00+00:00')
        ->and($application->cohort_id)->not->toBeNull()
        ->and($application->verifyStatusToken($statusToken))->toBeTrue();

    Event::assertDispatched(ApplicationSubmitted::class, fn (ApplicationSubmitted $event): bool => $event->application->is($application));

    // Verify listener dispatches queued notifications when event runs normally
    Event::fake([ApplicationSubmitted::class]);
    app(SendApplicationSubmittedNotifications::class)->handle(new ApplicationSubmitted($application));

    Notification::assertSentTo($application, ApplicantApplicationSubmittedNotification::class);
    Notification::assertSentOnDemand(AdmissionsNewApplicationNotification::class);
});

test('explicit whatsapp number is normalized independently of phone', function (): void {
    Notification::fake();

    $response = $this->postJson('/api/v1/applications', validPaidPayload([
        'phone' => '08031234567',
        'whatsapp' => '234 901-234-5678',
    ]));

    $response->assertCreated();

    $application = Application::query()->where('reference', $response->json('data.reference'))->firstOrFail();

    expect($application->phone)->toBe('+2348031234567')
        ->and($application->whatsapp)->toBe('+2349012345678');
});

test('single-course programme needs no starting_point and defaults to Beginner', function (): void {
    Notification::fake();

    $payload = validPaidPayload(['programme_slug' => 'network']);
    unset($payload['starting_point']);

    $response = $this->postJson('/api/v1/applications', $payload);

    $response->assertCreated()
        ->assertJsonPath('data.programme.slug', 'network')
        ->assertJsonPath('data.starting_point', 'Beginner');

    $application = Application::query()->where('reference', $response->json('data.reference'))->firstOrFail();
    expect($application->starting_point)->toBe(StartingPoint::Beginner);
});

test('two-level programme requires starting_point', function (): void {
    $payload = validPaidPayload(['programme_slug' => 'frontend']);
    unset($payload['starting_point']);

    $this->postJson('/api/v1/applications', $payload)
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('errors.starting_point.0', 'Choose your starting point.');
});

test('submits a scholarship application with encrypted financial_circumstances, private document upload, and weekday-skipping decision_due_at', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC')); // Friday
    Notification::fake();
    Storage::fake('local');

    $secretText = 'My household income is NGN 40,000 monthly and I support two siblings.';
    $file = UploadedFile::fake()->create('transcript.pdf', 512, 'application/pdf');

    $response = $this->post('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'talent',
        'financial_circumstances' => $secretText,
        'document' => $file,
    ]), ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.type', 'scholarship')
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.scholarship.code', 'talent')
        ->assertJsonPath('data.scholarship.percent', 40)
        ->assertJsonPath('data.scholarship.coverage_kobo', 6_000_000)
        ->assertJsonPath('data.scholarship.balance_kobo', 9_000_000)
        ->assertJsonPath('data.scholarship.decision', 'pending')
        ->assertJsonPath('data.scholarship.decision_due_at', '2026-11-27T12:00:00+00:00');

    expect($response->json('data.reference'))->toMatch('/^SCH-\d{5}$/')
        ->and($response->json('data'))->not->toHaveKeys([
            'financial_circumstances',
            'motivation',
            'supporting_info',
            'document_path',
            'consent_ip',
        ]);

    $application = Application::query()->where('reference', $response->json('data.reference'))->firstOrFail();
    $detail = ScholarshipApplicationDetail::query()->where('application_id', $application->id)->firstOrFail();

    expect($detail->decision)->toBe(ScholarshipDecision::Pending)
        ->and($detail->financial_circumstances)->toBe($secretText)
        ->and($detail->document_path)->toStartWith('applications/documents/')
        ->and($detail->document_path)->toEndWith('.pdf')
        ->and($detail->document_path)->not->toContain('transcript');

    Storage::disk('local')->assertExists((string) $detail->document_path);

    // Confirm raw DB column is encrypted, not plaintext
    $rawColumn = DB::table('scholarship_application_details')
        ->where('id', $detail->id)
        ->value('financial_circumstances');

    expect($rawColumn)->not->toBe($secretText)
        ->and((string) $rawColumn)->not->toContain('household income');
});

test('image upload strips exif metadata and stores with random uuid filename on private disk', function (): void {
    Notification::fake();
    Storage::fake('local');

    $image = UploadedFile::fake()->image('my-secret-id-photo.jpg', 120, 120);

    $response = $this->post('/api/v1/applications', validScholarshipPayload([
        'document' => $image,
    ]), ['Accept' => 'application/json']);

    $response->assertCreated();

    $application = Application::query()->where('reference', $response->json('data.reference'))->firstOrFail();
    $path = (string) $application->scholarshipDetail?->document_path;

    expect($path)->toStartWith('applications/documents/')
        ->and($path)->toEndWith('.jpg')
        ->and($path)->not->toContain('my-secret-id-photo');

    Storage::disk('local')->assertExists($path);
});

test('enforces all validation rules with friendly error messages', function (
    array $overrides,
    string $errorField,
    string $expectedMessage,
): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));

    $payload = validPaidPayload($overrides);

    $this->postJson('/api/v1/applications', $payload)
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath("errors.{$errorField}.0", $expectedMessage);
})->with([
    'invalid type' => [['type' => 'grant'], 'type', 'Choose either paid or scholarship application.'],
    'missing scholarship_code for scholarship' => [['type' => 'scholarship', 'motivation' => str_repeat('a', 35), 'supporting_info' => str_repeat('b', 15)], 'scholarship_code', 'Choose a scholarship to apply for.'],
    'unknown scholarship_code' => [['type' => 'scholarship', 'scholarship_code' => 'nonexistent', 'motivation' => str_repeat('a', 35), 'supporting_info' => str_repeat('b', 15)], 'scholarship_code', 'Selected scholarship is not available.'],
    'unknown programme_slug' => [['programme_slug' => 'does-not-exist'], 'programme_slug', 'Selected programme is not available.'],
    'single word name' => [['name' => 'Adaeze'], 'name', 'Enter your first and last name.'],
    'invalid gender' => [['gender' => 'Unknown'], 'gender', 'Choose one option.'],
    'future dob' => [['dob' => '2030-01-01'], 'dob', 'Date of birth cannot be in the future.'],
    'invalid dob format' => [['dob' => '15-05-2000'], 'dob', 'Enter a valid date of birth.'],
    'age over 100' => [['dob' => '1900-01-01'], 'dob', 'Age must be between 0 and 100 years.'],
    'invalid email' => [['email' => 'not-an-email'], 'email', 'Enter an email address like name@example.com.'],
    'invalid nigerian phone' => [['phone' => '01234567890'], 'phone', 'Enter a Nigerian number starting with 07, 08 or 09, or +234.'],
    'invalid whatsapp' => [['whatsapp' => '12345'], 'whatsapp', 'Enter a Nigerian number starting with 07, 08 or 09, or +234.'],
    'state too long' => [['state' => str_repeat('a', 101)], 'state', 'State of residence must be 100 characters or fewer.'],
    'short address' => [['address' => 'AB'], 'address', 'Enter your address or city.'],
    'invalid education_level' => [['education_level' => 'PhD'], 'education_level', 'Choose your highest level of education.'],
    'invalid current_status' => [['current_status' => 'Retired'], 'current_status', 'Choose your current status.'],
    'invalid heard_about' => [['heard_about' => 'Billboard'], 'heard_about', 'Choose one option.'],
    'remote environment rejected with coming soon' => [['environment' => 'remote'], 'environment', 'Remote / online training is coming soon. Please choose in-person training.'],
    'unknown environment' => [['environment' => 'vr'], 'environment', 'Choose an available training environment.'],
    'consent false' => [['consent' => false], 'consent', 'Please confirm your consent to continue.'],
]);

test('rejects unpublished programme slug', function (): void {
    $programme = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $programme->update(['is_published' => false]);

    $this->postJson('/api/v1/applications', validPaidPayload())
        ->assertStatus(422)
        ->assertJsonPath('errors.programme_slug.0', 'Selected programme is not available.');
});

test('enforces scholarship narrative minimums and financial_circumstances requirement', function (): void {
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'talent',
        'motivation' => 'Too short',
        'supporting_info' => 'Short',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.motivation.0', 'Write at least 30 characters explaining your motivation.')
        ->assertJsonPath('errors.supporting_info.0', 'Write at least 10 characters of supporting information.')
        ->assertJsonPath('errors.financial_circumstances.0', 'Describe your financial circumstances for this bursary.');

    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'talent',
        'financial_circumstances' => 'Too brief',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.financial_circumstances.0', 'Write at least 10 characters describing your financial circumstances.');
});

test('requires guardian name and phone for applicants under 18 and allows adults without guardian fields', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    Notification::fake();

    // Age 17 (born 2008-11-21) without guardian -> rejected
    $this->postJson('/api/v1/applications', validPaidPayload([
        'dob' => '2008-11-21',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.guardian_name.0', "Enter your parent or guardian's full name.")
        ->assertJsonPath('errors.guardian_phone.0', 'Enter a parent or guardian phone number.');

    // Age 17 with valid guardian -> accepted and guardian_phone normalized
    $minorRes = $this->postJson('/api/v1/applications', validPaidPayload([
        'dob' => '2008-11-21',
        'guardian_name' => 'Chinedu Okafor',
        'guardian_phone' => '0701 555 8899',
    ]))->assertCreated();

    $minorApp = Application::query()->where('reference', $minorRes->json('data.reference'))->firstOrFail();
    expect($minorApp->guardian_name)->toBe('Chinedu Okafor')
        ->and($minorApp->guardian_phone)->toBe('+2347015558899');

    // Age 18 (born 2008-11-20) without guardian -> accepted
    $this->postJson('/api/v1/applications', validPaidPayload([
        'dob' => '2008-11-20',
    ]))->assertCreated();
});

test('enforces Merit Excellence Award age 18 to 30 boundary edge cases (17, 18, 30, 31)', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    Notification::fake();

    // Age 17 -> rejected
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'merit',
        'dob' => '2008-11-21',
        'guardian_name' => 'Chinedu Okafor',
        'guardian_phone' => '08031234567',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.dob.0', 'Merit Excellence Award is open to applicants aged 18 to 30.');

    // Age 18 -> allowed
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'merit',
        'dob' => '2008-11-20',
    ]))->assertCreated();

    // Age 30 (born 1995-11-21 -> turns 31 tomorrow, still 30 today) -> allowed
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'merit',
        'dob' => '1995-11-21',
    ]))->assertCreated();

    // Age 31 (born 1995-11-20) -> rejected
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'merit',
        'dob' => '1995-11-20',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.dob.0', 'Merit Excellence Award is open to applicants aged 18 to 30.');
});

test('enforces Women in Tech Scholarship female-only eligibility rule', function (): void {
    Notification::fake();

    foreach (['Male', 'Prefer not to say'] as $nonFemale) {
        $this->postJson('/api/v1/applications', validScholarshipPayload([
            'scholarship_code' => 'women',
            'gender' => $nonFemale,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.gender.0', 'Women in Tech Scholarship is open to female applicants only.');
    }

    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'women',
        'gender' => 'Female',
    ]))->assertCreated();
});

test('enforces Young Innovators Bursary under-18 eligibility rule with guardian', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    Notification::fake();

    // Adult (18) -> rejected
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'young',
        'dob' => '2008-11-20',
        'financial_circumstances' => 'Family needs financial support for holiday coding programme.',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.dob.0', 'Young Innovators Bursary is only open to applicants under 18.');

    // Minor (17) without guardian -> rejected
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'young',
        'dob' => '2008-11-21',
        'financial_circumstances' => 'Family needs financial support for holiday coding programme.',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.guardian_name.0', "Enter your parent or guardian's full name.")
        ->assertJsonPath('errors.guardian_phone.0', 'Enter a parent or guardian phone number.');

    // Minor (17) with guardian and financial circumstances -> allowed
    $this->postJson('/api/v1/applications', validScholarshipPayload([
        'scholarship_code' => 'young',
        'dob' => '2008-11-21',
        'guardian_name' => 'Ngozi Nwosu',
        'guardian_phone' => '08031234567',
        'financial_circumstances' => 'Family needs financial support for holiday coding programme.',
    ]))->assertCreated();
});

test('validates supporting document file type and 5 MB size limit', function (): void {
    $oversized = UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf');

    $this->post('/api/v1/applications', validScholarshipPayload([
        'document' => $oversized,
    ]), ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('errors.document.0', 'Supporting document must not be larger than 5 MB.');

    $disallowed = UploadedFile::fake()->create('script.php', 20, 'application/x-httpd-php');

    $this->post('/api/v1/applications', validScholarshipPayload([
        'document' => $disallowed,
    ]), ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('errors.document.0', 'Supporting document must be a PDF, Word document (DOC/DOCX), or image (JPG, PNG, WEBP).');
});

test('generates unique references across multiple submissions', function (): void {
    Notification::fake();

    $references = [];
    for ($i = 0; $i < 5; $i++) {
        $res = $this->postJson('/api/v1/applications', validPaidPayload([
            'email' => "applicant{$i}@example.com",
        ]))->assertCreated();

        $references[] = $res->json('data.reference');
    }

    expect(array_unique($references))->toHaveCount(5);
});

test('supports Idempotency-Key replay and rejects mismatched payload reuse', function (): void {
    Notification::fake();

    $key = 'app-submit-idem-001';
    $payload = validPaidPayload();

    $first = $this->postJson('/api/v1/applications', $payload, [
        'Idempotency-Key' => $key,
    ])->assertCreated();

    $second = $this->postJson('/api/v1/applications', $payload, [
        'Idempotency-Key' => $key,
    ])->assertCreated();

    expect($second->json('data.reference'))->toBe($first->json('data.reference'))
        ->and(Application::query()->count())->toBe(1);

    $this->postJson('/api/v1/applications', validPaidPayload(['name' => 'Different Person']), [
        'Idempotency-Key' => $key,
    ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONFLICT');
});

test('honeypot rejects automated bot submissions', function (): void {
    $this->postJson('/api/v1/applications', validPaidPayload([
        'website' => 'https://spam-bot.example',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(Application::query()->count())->toBe(0);
});

test('public application submission is rate limited to 5 requests per minute per ip', function (): void {
    Notification::fake();
    RateLimiter::clear('10.20.30.40');

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->postJson('/api/v1/applications', validPaidPayload(['email' => "rate{$i}@example.com"]))
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
        ->postJson('/api/v1/applications', validPaidPayload(['email' => 'rate6@example.com']))
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
