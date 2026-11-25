<?php

declare(strict_types=1);

use App\Actions\Admin\Certificates\CertificateEligibility;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\Certificate;
use App\Models\Certification;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\ProgrammeVersion;
use App\Models\SessionAttendance;
use App\Notifications\CertificateIssuedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

const CERTIFICATES = '/api/v1/admin/certificates';

beforeEach(function (): void {
    Notification::fake();
    Storage::fake((string) config('tfn.private_media_disk', 'local'));
    seedRolesAndPermissions();
});

/**
 * An active learner with `$present` of `$sessions` attended and the given assessment.
 *
 * @param  array<string, mixed>|null  $assessment  null = nothing recorded
 * @param  array<string, mixed>  $applicant
 */
function candidate(?array $assessment = [], int $present = 5, int $sessions = 5, array $applicant = [], EnrolmentStatus $status = EnrolmentStatus::Active): Enrolment
{
    $cohort = Cohort::factory()->create();
    $application = Application::factory()->create(['programme_id' => $cohort->programme_id, ...$applicant]);
    $enrolment = Enrolment::factory()->create(['application_id' => $application->id, 'cohort_id' => $cohort->id, 'status' => $status]);

    for ($i = 0; $i < $sessions; $i++) {
        $session = ClassSession::factory()->create(['cohort_id' => $cohort->id]);
        SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $enrolment->id, 'present' => $i < $present]);
    }

    if ($assessment !== null) {
        EnrolmentAssessment::query()->create([
            'enrolment_id' => $enrolment->id,
            'completion_percent' => 90,
            'average_grade' => 60,
            'capstone_approved' => true,
            ...$assessment,
        ]);
    }

    return $enrolment;
}

// Eligibility ----------------------------------------------------------------

test('eligibility maths at every threshold, with the ready list agreeing', function (?array $assessment, int $present, int $sessions, bool $ready): void {
    $enrolment = candidate($assessment, $present, $sessions);
    $eligibility = app(CertificateEligibility::class);

    expect($eligibility->evaluate($enrolment)['ready'])->toBe($ready)
        ->and($eligibility->scopeReady(Enrolment::query())->whereKey($enrolment->id)->exists())->toBe($ready);
})->with([
    'exactly on every threshold' => [[], 4, 5, true],
    'completion below' => [['completion_percent' => 89], 5, 5, false],
    'grade below' => [['average_grade' => 59], 5, 5, false],
    'attendance below (3 of 4 = 75%)' => [[], 3, 4, false],
    'attendance just below (7 of 9 = 77.8%)' => [[], 7, 9, false],
    'capstone not approved' => [['capstone_approved' => false], 5, 5, false],
    'no sessions recorded' => [[], 0, 0, false],
    'nothing assessed' => [null, 5, 5, false],
    'completion missing' => [['completion_percent' => null], 5, 5, false],
    'recommended despite failing rules' => [['completion_percent' => 10, 'capstone_approved' => false, 'facilitator_recommended' => true], 0, 0, true],
]);

test('only active or completed learners can be ready', function (EnrolmentStatus $status): void {
    $enrolment = candidate(['facilitator_recommended' => true], status: $status);
    $eligibility = app(CertificateEligibility::class);

    expect($eligibility->evaluate($enrolment)['ready'])->toBeFalse()
        ->and($eligibility->scopeReady(Enrolment::query())->count())->toBe(0);
})->with([EnrolmentStatus::AwaitingPayment, EnrolmentStatus::Paid, EnrolmentStatus::Withdrawn]);

test('unmarked sessions count as absent, and sessions without attendance are ignored', function (): void {
    $enrolment = candidate([], 4, 4);
    ClassSession::factory()->create(['cohort_id' => $enrolment->cohort_id]);

    // A session where only someone else was marked.
    $other = ClassSession::factory()->create(['cohort_id' => $enrolment->cohort_id]);
    $classmate = Enrolment::factory()->create(['cohort_id' => $enrolment->cohort_id]);
    SessionAttendance::query()->create(['class_session_id' => $other->id, 'enrolment_id' => $classmate->id, 'present' => true]);

    $result = app(CertificateEligibility::class)->evaluate($enrolment);

    expect($result['sessions_recorded'])->toBe(5)
        ->and($result['sessions_attended'])->toBe(4)
        ->and($result['attendance_percent'])->toBe(80.0);
});

test('assessments are recorded and audited, and edited rules take effect', function (): void {
    $actor = actingAsRole('admin');
    $enrolment = candidate(null);
    $url = CERTIFICATES."/assessments/{$enrolment->id}";

    $this->putJson($url, [])->assertUnprocessable();
    $this->putJson($url, ['completion_percent' => 101])->assertUnprocessable();
    $this->putJson($url, ['completion_percent' => 70, 'average_grade' => 80, 'capstone_approved' => true])
        ->assertOk()->assertJsonPath('data.ready', false);
    $this->getJson($url)->assertOk()->assertJsonPath('data.completion_percent', 70);

    $this->putJson(CERTIFICATES.'/rules', ['min_completion' => 70])->assertOk()
        ->assertJsonPath('data.min_completion', 70)->assertJsonPath('data.min_attendance', 80);
    $this->getJson(CERTIFICATES.'/rules')->assertJsonPath('data.require_capstone', true);
    $this->getJson($url)->assertJsonPath('data.ready', true);
    $this->getJson(CERTIFICATES.'/ready')->assertJsonPath('data.0.enrolment_id', $enrolment->id);

    $this->putJson(CERTIFICATES.'/rules', ['min_grade' => 101])->assertUnprocessable();
    $this->putJson(CERTIFICATES.'/rules', [])->assertUnprocessable();

    expect(auditCount('certificate.assessment_recorded', $actor->id))->toBe(1)
        ->and(auditCount('settings.updated', $actor->id))->toBe(1);

    $unpaid = candidate(null, status: EnrolmentStatus::AwaitingPayment);
    $this->putJson(CERTIFICATES."/assessments/{$unpaid->id}", ['completion_percent' => 1])->assertConflict();
});

test('switching every rule off makes every active learner ready', function (): void {
    actingAsRole('super-admin');
    candidate(null, 0, 0);

    $this->putJson(CERTIFICATES.'/rules', ['min_completion' => 0, 'min_attendance' => 0, 'min_grade' => 0, 'require_capstone' => false])->assertOk();
    $this->getJson(CERTIFICATES.'/ready')->assertOk()->assertJsonCount(1, 'data');
});

// Issuing ---------------------------------------------------------------------

test('issuing numbers sequentially, completes the enrolment, generates the PDF and emails the learner', function (): void {
    config(['tfn.certificate_verify_url' => 'https://example.com/verify?number={number}']);
    Certificate::factory()->create(['number' => 'TFN-CERT-0007']);
    $actor = actingAsRole('admin');
    $first = candidate();
    $second = candidate();

    $id = $this->postJson(CERTIFICATES, ['enrolment_id' => $first->id])
        ->assertCreated()
        ->assertJsonPath('data.number', 'TFN-CERT-0008')
        ->assertJsonPath('data.status', 'valid')
        ->assertJsonPath('data.holder_name', $first->application->name)
        ->assertJsonPath('data.verify_url', 'https://example.com/verify?number=TFN-CERT-0008')
        ->assertJsonPath('data.pdf_ready', true)
        ->json('data.id');

    // A number added by hand is skipped, not collided with.
    Certificate::factory()->create(['number' => 'TFN-CERT-0009']);
    $this->postJson(CERTIFICATES, ['enrolment_id' => $second->id])->assertJsonPath('data.number', 'TFN-CERT-0010');

    expect($first->refresh()->status)->toBe(EnrolmentStatus::Completed)
        ->and(auditCount('certificate.issued', $actor->id))->toBe(2);
    Notification::assertSentToTimes($first->application, CertificateIssuedNotification::class, 1);

    $this->get(CERTIFICATES."/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('a second issue for the same learner is refused and takes no number', function (): void {
    actingAsRole('super-admin');
    $enrolment = candidate();

    $this->postJson(CERTIFICATES, ['enrolment_id' => $enrolment->id])->assertCreated()->assertJsonPath('data.number', 'TFN-CERT-0001');
    $this->postJson(CERTIFICATES, ['enrolment_id' => $enrolment->id])->assertConflict();
    $this->postJson(CERTIFICATES, ['enrolment_id' => candidate()->id])->assertJsonPath('data.number', 'TFN-CERT-0002');

    expect(Certificate::query()->where('enrolment_id', $enrolment->id)->count())->toBe(1);

    // The database itself refuses a second valid certificate for one enrolment.
    expect(fn () => Certificate::factory()->create()->forceFill(['active_enrolment_id' => $enrolment->id])->save())
        ->toThrow(UniqueConstraintViolationException::class);
});

test('a learner who is not ready is refused', function (): void {
    actingAsRole('super-admin');
    $enrolment = candidate(['average_grade' => 10]);

    $this->postJson(CERTIFICATES, ['enrolment_id' => $enrolment->id])->assertConflict();
    $this->postJson(CERTIFICATES, [])->assertUnprocessable();

    expect(Certificate::query()->count())->toBe(0)
        ->and($enrolment->refresh()->status)->toBe(EnrolmentStatus::Active);
});

test('the level comes from the starting point, and must be chosen when that does not settle it', function (): void {
    actingAsRole('super-admin');
    $twoLevels = static function (string $startingPoint): Enrolment {
        $enrolment = candidate(applicant: ['starting_point' => $startingPoint]);

        foreach (['Beginner', 'Advanced'] as $kind) {
            ProgrammeLevel::factory()->create(['programme_id' => $enrolment->programme_id, 'kind' => $kind]);
        }

        return $enrolment;
    };

    $this->postJson(CERTIFICATES, ['enrolment_id' => $twoLevels('Advanced')->id])->assertJsonPath('data.level', 'Advanced');

    $unsure = $twoLevels('Unsure');
    $this->postJson(CERTIFICATES, ['enrolment_id' => $unsure->id])->assertUnprocessable()->assertJsonValidationErrors(['level']);
    $this->postJson(CERTIFICATES, ['enrolment_id' => $unsure->id, 'level' => 'Single course'])->assertUnprocessable();
    $this->postJson(CERTIFICATES, ['enrolment_id' => $unsure->id, 'level' => 'Beginner'])->assertCreated();
});

// Revoke, reissue, verify ------------------------------------------------------

test('revoking takes effect on both public checks at once and blocks the download', function (): void {
    $actor = actingAsRole('super-admin');
    $enrolment = candidate();
    $certificate = $this->postJson(CERTIFICATES, ['enrolment_id' => $enrolment->id])->json('data');
    $public = '/api/v1/public/certificates/'.strtolower($certificate['number']);

    $this->getJson($public)->assertOk()
        ->assertJsonPath('data.valid', true)
        ->assertJsonPath('data.status', 'valid');

    $url = CERTIFICATES."/{$certificate['id']}";
    $this->postJson("{$url}/revoke", [])->assertUnprocessable();
    $this->postJson("{$url}/revoke", ['reason' => 'Issued in error'])->assertOk()->assertJsonPath('data.status', 'revoked');
    $this->postJson("{$url}/revoke", ['reason' => 'Again'])->assertOk()->assertJsonPath('data.revoke_reason', 'Issued in error');

    $response = $this->getJson($public)->assertOk()
        ->assertJsonPath('data.valid', false)
        ->assertJsonPath('data.status', 'revoked');
    expect(array_keys($response->json('data')))->toBe(['number', 'holder_name', 'programme', 'level', 'issued_at', 'status', 'valid'])
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    $this->getJson("/api/v1/certificates/verify/{$certificate['number']}")->assertJsonPath('data.status', 'revoked');
    $this->getJson("{$url}/pdf")->assertConflict();
    $this->getJson('/api/v1/public/certificates/TFN-CERT-9999')->assertNotFound();

    expect(auditCount('certificate.revoked', $actor->id))->toBe(1)
        ->and($enrolment->refresh()->status)->toBe(EnrolmentStatus::Completed);

    // A revoked learner is replaced by reissue, not issued afresh.
    $this->postJson(CERTIFICATES, ['enrolment_id' => $enrolment->id])->assertConflict();
    $this->getJson(CERTIFICATES.'/ready')->assertJsonCount(0, 'data');
});

test('reissuing revokes the old number and links a corrected replacement', function (): void {
    $actor = actingAsRole('super-admin');
    $enrolment = candidate();
    $old = $this->postJson(CERTIFICATES, ['enrolment_id' => $enrolment->id])->json('data');

    $new = $this->postJson(CERTIFICATES."/{$old['id']}/reissue", ['reason' => 'Name misspelt', 'holder_name' => 'Ada Obi'])
        ->assertCreated()
        ->assertJsonPath('data.holder_name', 'Ada Obi')
        ->assertJsonPath('data.number', 'TFN-CERT-0002')
        ->assertJsonPath('data.reissued_from_id', $old['id'])
        ->json('data');

    $this->getJson("/api/v1/public/certificates/{$old['number']}")->assertJsonPath('data.valid', false);
    $this->getJson("/api/v1/public/certificates/{$new['number']}")->assertJsonPath('data.valid', true);
    $this->postJson(CERTIFICATES."/{$old['id']}/reissue", ['reason' => 'Again'])->assertConflict();

    expect(Certificate::query()->where('active_enrolment_id', $enrolment->id)->count())->toBe(1)
        ->and(auditCount('certificate.reissued', $actor->id))->toBe(1);
    Notification::assertSentToTimes($enrolment->application, CertificateIssuedNotification::class, 2);
});

test('a certificate from before this stage can be downloaded and reissued', function (): void {
    actingAsRole('super-admin');
    $legacy = Certificate::factory()->create(['number' => 'TFN-CERT-0003']);

    $this->get(CERTIFICATES."/{$legacy->id}/pdf")->assertOk();
    $this->postJson(CERTIFICATES."/{$legacy->id}/reissue", ['reason' => 'Lost copy'])->assertCreated()->assertJsonPath('data.number', 'TFN-CERT-0004');
});

test('the public check is throttled', function (): void {
    for ($i = 0; $i < 10; $i++) {
        $this->getJson('/api/v1/public/certificates/TFN-CERT-9999')->assertNotFound();
    }

    $this->getJson('/api/v1/public/certificates/TFN-CERT-9999')->assertTooManyRequests();
});

// Lists and permissions --------------------------------------------------------

test('the certificate list supports search, every filter, every sort and pagination bounds', function (): void {
    actingAsRole('super-admin');
    $data = Programme::factory()->create();
    Certificate::factory()->create(['number' => 'TFN-CERT-0001', 'holder_name' => 'Ada', 'programme_id' => $data->id, 'issued_at' => '2026-01-01']);
    Certificate::factory()->revoked()->create(['number' => 'TFN-CERT-0002', 'holder_name' => 'Bola', 'level' => 'Advanced', 'issued_at' => '2026-06-01']);

    $names = fn (string $query): array => $this->getJson(CERTIFICATES."?{$query}")->assertOk()->json('data.*.holder_name');

    expect($names(''))->toBe(['Bola', 'Ada'])
        ->and($names('q=ada'))->toBe(['Ada'])
        ->and($names('q=0002'))->toBe(['Bola'])
        ->and($names('filter[status]=revoked'))->toBe(['Bola'])
        ->and($names("filter[programme_id]={$data->id}"))->toBe(['Ada'])
        ->and($names('filter[level]=Advanced'))->toBe(['Bola'])
        ->and($names('filter[issued_from]=2026-03-01'))->toBe(['Bola'])
        ->and($names('filter[issued_to]=2026-03-01'))->toBe(['Ada']);

    foreach (['number', 'holder_name', 'issued_at'] as $sort) {
        expect($names("sort={$sort}"))->toBe(['Ada', 'Bola'], $sort)
            ->and($names("sort=-{$sort}"))->toBe(['Bola', 'Ada'], "-{$sort}");
    }

    $this->getJson(CERTIFICATES.'?per_page=1&page=2')->assertJsonPath('data.0.holder_name', 'Ada')->assertJsonPath('meta.total', 2);
    $this->getJson(CERTIFICATES.'?per_page=101')->assertUnprocessable();
    $this->getJson(CERTIFICATES.'?filter[revoke_reason]=x')->assertUnprocessable();
    $this->getJson(CERTIFICATES.'?sort=revoke_reason')->assertUnprocessable();
});

test('the ready list supports search, filters, sorts and pagination bounds', function (): void {
    actingAsRole('super-admin');
    $ada = candidate(applicant: ['name' => 'Ada Obi']);
    $bola = candidate(applicant: ['name' => 'Bola Ade'], status: EnrolmentStatus::Completed);
    $ada->update(['activated_at' => now()->subDay()]);
    $bola->update(['activated_at' => now()]);
    Enrolment::query()->whereKey($ada->id)->update(['created_at' => now()->subDay()]);

    $names = fn (string $query): array => $this->getJson(CERTIFICATES."/ready?{$query}")->assertOk()->json('data.*.name');

    expect($names('q=ada obi'))->toBe(['Ada Obi'])
        ->and($names("filter[programme_id]={$bola->programme_id}"))->toBe(['Bola Ade'])
        ->and($names("filter[cohort_id]={$ada->cohort_id}"))->toBe(['Ada Obi'])
        ->and($names('filter[status]=completed'))->toBe(['Bola Ade']);

    foreach (['activated_at', 'created_at'] as $sort) {
        expect($names("sort={$sort}"))->toBe(['Ada Obi', 'Bola Ade'], $sort)
            ->and($names("sort=-{$sort}"))->toBe(['Bola Ade', 'Ada Obi'], "-{$sort}");
    }

    $this->getJson(CERTIFICATES.'/ready?per_page=101')->assertUnprocessable();
    $this->getJson(CERTIFICATES.'/ready?filter[email]=x')->assertUnprocessable();
    $this->getJson(CERTIFICATES.'/ready?sort=name')->assertUnprocessable();
});

test('certificate permissions: reading is not issuing, and reissue needs both', function (): void {
    $certificate = Certificate::factory()->create();
    $url = CERTIFICATES."/{$certificate->id}";

    actingAsRole('admissions-officer');
    $this->getJson(CERTIFICATES)->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'certificates.view-any', 'certificates.view']);
    $this->getJson(CERTIFICATES)->assertOk();
    $this->getJson($url)->assertOk();
    $this->postJson(CERTIFICATES, [])->assertForbidden();
    $this->putJson(CERTIFICATES.'/rules', ['min_grade' => 1])->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'certificates.issue']);
    $this->postJson("{$url}/reissue", ['reason' => 'x y z'])->assertForbidden();
    $this->postJson("{$url}/revoke", ['reason' => 'x y z'])->assertForbidden();

    actingAsRole('super-admin');
    $this->getJson(CERTIFICATES.'/00000000-0000-7000-8000-000000000000')->assertNotFound();
    $this->getJson(CERTIFICATES.'/not-a-uuid')->assertNotFound();
});

// Certification catalogue -------------------------------------------------------

test('certifications can be created, renamed and deleted, with live pages protected', function (): void {
    $actor = actingAsRole('content-manager');
    $url = '/api/v1/admin/certifications';

    $id = $this->postJson($url, ['name' => '  AWS   Cloud Practitioner '])
        ->assertCreated()->assertJsonPath('data.name', 'AWS Cloud Practitioner')->json('data.id');
    $this->postJson($url, ['name' => 'aws cloud practitioner'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $this->postJson($url, [])->assertUnprocessable();

    $programme = Programme::factory()->create();
    $programme->certifications()->attach($id, ['sort_order' => 1]);

    $this->patchJson("{$url}/{$id}", ['name' => 'AWS Certified Cloud Practitioner'])
        ->assertOk()->assertJsonPath('data.programmes_count', 1);
    expect(ProgrammeVersion::query()->where('programme_id', $programme->id)->firstOrFail()->snapshot['certifications'])
        ->toBe(['AWS Cloud Practitioner']);

    $this->getJson("{$url}/{$id}")->assertOk()->assertJsonPath('data.programmes.0.id', $programme->id);
    $this->deleteJson("{$url}/{$id}")->assertConflict();

    $programme->certifications()->detach($id);
    $this->deleteJson("{$url}/{$id}")->assertNoContent();

    expect(Certification::query()->count())->toBe(0)
        ->and(auditCount('programme.certification_created', $actor->id))->toBe(1)
        ->and(auditCount('programme.certification_updated', $actor->id))->toBe(1)
        ->and(auditCount('programme.certification_deleted', $actor->id))->toBe(1);

    actingAsRole('support');
    $this->postJson($url, ['name' => 'Nope'])->assertForbidden();
});
