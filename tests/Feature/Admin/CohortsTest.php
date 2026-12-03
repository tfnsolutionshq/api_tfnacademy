<?php

declare(strict_types=1);

use App\Actions\Payments\ReserveSeat;
use App\Enums\CohortStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\SeatReservation;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

const COHORTS = '/api/v1/admin/cohorts';

/**
 * A learner holding a seat, created through the live seat-reservation action.
 */
function learnerIn(Cohort $cohort, bool $paid = true, array $attributes = []): Enrolment
{
    $application = Application::factory()->create([
        'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, ...$attributes,
    ]);
    $reservation = app(ReserveSeat::class)->handle($cohort->refresh(), $application);

    if ($paid) {
        $cohort->refresh();
        $cohort->update(['seats_reserved' => $cohort->seats_reserved - 1, 'seats_taken' => $cohort->seats_taken + 1]);
        $reservation->update(['status' => 'converted', 'converted_at' => now()]);
    }

    return Enrolment::query()->where('application_id', $application->id)->firstOrFail();
}

test('a cohort is created as a draft, takes naira, and does not change the public intake until opened', function (): void {
    $actor = actingAsRole('admissions-officer');
    $programme = Programme::factory()->create();
    $current = Cohort::factory()->create(['programme_id' => $programme->id, 'name' => 'Current Cohort']);

    $response = $this->postJson(COHORTS, [
        'programme_id' => $programme->id, 'name' => 'January', 'mode' => 'hybrid', 'capacity' => 10,
        'start_date' => '2027-01-10', 'end_date' => '2027-03-10', 'fee' => '200000',
        'weekly_days' => ['mon', 'wed'], 'start_time' => '09:00', 'session_minutes' => 120,
    ])->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.fee_kobo', 20000000)
        ->assertJsonPath('data.fee', '200000.00')
        ->assertJsonPath('data.seats_left', 10)
        ->assertJsonPath('data.is_current_intake', false);

    $id = $response->json('data.id');
    $public = "/api/v1/programmes/{$programme->slug}";
    $this->getJson($public)->assertJsonPath('data.cohort.id', $current->id)->assertJsonPath('data.fee_kobo', 15000000);

    // Existing behaviour: a dated open cohort ranks ahead of the undated one.
    $this->postJson(COHORTS."/{$id}/open")->assertOk()->assertJsonPath('data.is_current_intake', true);
    $this->getJson($public)->assertJsonPath('data.cohort.id', $id)->assertJsonPath('data.fee_kobo', 20000000);

    $this->postJson(COHORTS."/{$id}/close")->assertOk()->assertJsonPath('data.status', 'draft');
    $this->getJson($public)->assertJsonPath('data.cohort.id', $current->id);

    expect(auditCount('cohort.created', $actor->id))->toBe(1)
        ->and(auditCount('cohort.opened', $actor->id))->toBe(1)
        ->and(auditCount('cohort.closed', $actor->id))->toBe(1);
});

test('cohorts need a published programme and valid input', function (): void {
    actingAsRole('super-admin');
    $draft = Programme::factory()->unpublished()->create();

    $this->postJson(COHORTS, ['programme_id' => $draft->id, 'name' => 'X', 'mode' => 'hybrid', 'capacity' => 5])->assertConflict();
    $this->postJson(COHORTS, [
        'programme_id' => $draft->id, 'name' => 'X', 'mode' => 'nope', 'capacity' => -1, 'fee' => '1.005',
        'start_date' => '2027-02-01', 'end_date' => '2027-01-01',
    ])->assertUnprocessable()->assertJsonValidationErrors(['mode', 'capacity', 'fee', 'end_date']);

    $closed = Cohort::factory()->draft()->create(['programme_id' => $draft->id]);
    $this->postJson(COHORTS."/{$closed->id}/open")->assertConflict();
});

test('a running cohort cannot be closed or reopened, and steps are idempotent', function (): void {
    actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();
    $url = COHORTS."/{$cohort->id}";

    $this->postJson("{$url}/complete")->assertConflict();
    $this->postJson("{$url}/start")->assertOk()->assertJsonPath('data.status', 'running');
    $this->postJson("{$url}/start")->assertOk();
    $this->postJson("{$url}/close")->assertConflict();
    $this->postJson("{$url}/open")->assertConflict();
    expect($cohort->refresh()->status)->toBe(CohortStatus::Running);

    $this->postJson("{$url}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
    $this->postJson("{$url}/complete")->assertOk();
    $this->postJson("{$url}/start")->assertConflict();

    expect(auditCount('cohort.started'))->toBe(1)->and(auditCount('cohort.completed'))->toBe(1);
});

test('closed and running cohorts refuse new seats', function (string $step): void {
    actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();
    $this->postJson(COHORTS."/{$cohort->id}/{$step}")->assertOk();

    app(ReserveSeat::class)->handle($cohort->refresh(), Application::factory()->create());
})->with(['close', 'start'])->throws(ConflictHttpException::class);

test('seats left is capacity minus held and taken seats, and full is derived', function (): void {
    actingAsRole('super-admin');
    $cohort = Cohort::factory()->create(['seats_total' => 2]);
    learnerIn($cohort, paid: true);
    learnerIn($cohort, paid: false);

    $this->getJson(COHORTS."/{$cohort->id}")->assertOk()
        ->assertJsonPath('data.seats_taken', 1)
        ->assertJsonPath('data.seats_reserved', 1)
        ->assertJsonPath('data.seats_left', 0)
        ->assertJsonPath('data.is_full', true)
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.display_status', 'full');

    $this->patchJson(COHORTS."/{$cohort->id}", ['capacity' => 1])->assertConflict();
    $this->patchJson(COHORTS."/{$cohort->id}", ['capacity' => 5, 'name' => 'Bigger'])
        ->assertOk()->assertJsonPath('data.seats_left', 3)->assertJsonPath('data.seats_taken', 1);

    expect(auditCount('cohort.updated'))->toBe(1);
});

test('pending applications without a seat are reported on the cohort', function (): void {
    actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();
    Application::factory()->create(['programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id]);
    learnerIn($cohort);

    $this->getJson(COHORTS."/{$cohort->id}")->assertJsonPath('data.pending_applications_count', 1);
});

test('moving a learner shifts the seat, application and enrolment once', function (bool $paid, string $counter): void {
    $actor = actingAsRole('admissions-officer');
    $from = Cohort::factory()->create();
    $to = Cohort::factory()->create(['programme_id' => $from->programme_id]);
    $enrolment = learnerIn($from, $paid);
    $url = COHORTS."/{$from->id}/members/{$enrolment->id}/move";

    $this->postJson($url, ['target_cohort_id' => $to->id])->assertOk()->assertJsonPath('data.cohort_id', $to->id);
    $this->postJson($url, ['target_cohort_id' => $to->id])->assertOk();

    expect($from->refresh()->{$counter})->toBe(0)
        ->and($to->refresh()->{$counter})->toBe(1)
        ->and($enrolment->refresh()->cohort_id)->toBe($to->id)
        ->and($enrolment->application->cohort_id)->toBe($to->id)
        ->and(SeatReservation::query()->value('cohort_id'))->toBe($to->id)
        ->and(auditCount('enrolment.moved', $actor->id))->toBe(1);
})->with([
    'paid learner' => [true, 'seats_taken'],
    'seat hold' => [false, 'seats_reserved'],
]);

test('a move needs an open cohort of the same programme with a free seat', function (): void {
    actingAsRole('super-admin');
    $from = Cohort::factory()->create();
    $enrolment = learnerIn($from);
    $sibling = fn (array $attributes = []): Cohort => Cohort::factory()->create(['programme_id' => $from->programme_id, ...$attributes]);
    $url = COHORTS."/{$from->id}/members/{$enrolment->id}/move";

    $full = $sibling(['seats_total' => 1, 'seats_taken' => 1]);
    $draft = $sibling(['status' => CohortStatus::Draft]);
    $running = $sibling(['status' => CohortStatus::Running]);
    $otherProgramme = Cohort::factory()->create();

    foreach ([$full, $draft, $running, $otherProgramme] as $target) {
        $this->postJson($url, ['target_cohort_id' => $target->id])->assertConflict();
    }

    expect($from->refresh()->seats_taken)->toBe(1)
        ->and($full->refresh()->seats_taken)->toBe(1)
        ->and($enrolment->refresh()->cohort_id)->toBe($from->id)
        ->and(auditCount('enrolment.moved'))->toBe(0);

    // Moving within the same cohort is a no-op, and the route cohort must be the learner's.
    $this->postJson($url, ['target_cohort_id' => $from->id])->assertOk();
    $this->postJson(COHORTS."/{$draft->id}/members/{$enrolment->id}/move", ['target_cohort_id' => $sibling()->id])->assertNotFound();

    $enrolment->update(['status' => EnrolmentStatus::Withdrawn]);
    $this->postJson($url, ['target_cohort_id' => $sibling()->id])->assertConflict();
});

test('facilitators are assigned with a role, and must be active facilitator accounts', function (): void {
    $actor = actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create();
    $instructor = userWithRole('instructor', ['name' => 'Ngozi']);
    $url = COHORTS."/{$cohort->id}/facilitators";

    $this->postJson($url, ['user_id' => userWithRole('support')->id, 'role' => 'lead'])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id']);
    $this->postJson($url, ['user_id' => userWithRole('instructor', ['is_active' => false])->id, 'role' => 'lead'])
        ->assertUnprocessable();

    $this->postJson($url, ['user_id' => $instructor->id, 'role' => 'lead'])
        ->assertOk()->assertJsonPath('data.facilitators.0.name', 'Ngozi');
    $this->postJson($url, ['user_id' => $instructor->id, 'role' => 'lead'])->assertOk();
    $this->postJson($url, ['user_id' => $instructor->id, 'role' => 'mentor'])
        ->assertOk()->assertJsonPath('data.facilitators.0.role', 'mentor');

    expect(CohortFacilitator::query()->count())->toBe(1)
        ->and(auditCount('facilitator.assigned', $actor->id))->toBe(2);

    $this->deleteJson("{$url}/{$instructor->id}")->assertNoContent();
    $this->deleteJson("{$url}/{$instructor->id}")->assertNoContent();

    expect(CohortFacilitator::query()->count())->toBe(0)
        ->and(auditCount('facilitator.unassigned'))->toBe(1);
});

test('deactivating or deleting a facilitator removes them from every cohort', function (string $how): void {
    actingAsRole('super-admin');
    $instructor = userWithRole('instructor');

    foreach (Cohort::factory()->count(2)->create() as $cohort) {
        $this->postJson(COHORTS."/{$cohort->id}/facilitators", ['user_id' => $instructor->id, 'role' => 'lead'])->assertOk();
    }

    $how === 'deactivate'
        ? $this->postJson("/api/v1/admin/staff/{$instructor->id}/deactivate")->assertOk()
        : $this->deleteJson("/api/v1/admin/staff/{$instructor->id}")->assertNoContent();

    expect(CohortFacilitator::query()->count())->toBe(0)
        ->and(auditCount('facilitator.unassigned_all'))->toBe(1);
})->with(['deactivate', 'delete']);

test('only unused cohorts can be deleted', function (): void {
    actingAsRole('super-admin');
    $used = Cohort::factory()->create();
    learnerIn($used);
    $running = Cohort::factory()->create(['status' => CohortStatus::Running]);
    $unused = Cohort::factory()->create();

    $this->deleteJson(COHORTS."/{$used->id}")->assertConflict();
    $this->deleteJson(COHORTS."/{$running->id}")->assertConflict();
    $this->deleteJson(COHORTS."/{$unused->id}")->assertNoContent();

    expect(auditCount('cohort.deleted'))->toBe(1);
});

test('cohort permissions follow the roles, and capacity needs the seats permission', function (): void {
    $cohort = Cohort::factory()->create();

    actingAsRole('finance-officer');
    $this->getJson(COHORTS)->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'cohorts.update']);
    $this->patchJson(COHORTS."/{$cohort->id}", ['name' => 'Fine'])->assertOk();
    $this->patchJson(COHORTS."/{$cohort->id}", ['capacity' => 99])->assertForbidden();

    actingAsRole('admissions-officer');
    $this->deleteJson(COHORTS."/{$cohort->id}")->assertForbidden();
});

test('the cohort list supports search, every filter and every sort', function (): void {
    actingAsRole('super-admin');
    $data = Programme::factory()->create(['name' => 'Data Science']);
    $alpha = Cohort::factory()->create([
        'name' => 'Alpha', 'programme_id' => $data->id, 'start_date' => '2027-01-01', 'seats_total' => 5,
        'mode' => 'hybrid', 'venue' => 'Awka',
    ]);
    Cohort::factory()->draft()->create(['name' => 'Bravo', 'start_date' => '2027-06-01', 'seats_total' => 9, 'mode' => 'online_live']);
    Cohort::query()->whereKey($alpha->id)->update(['created_at' => now()->subDay()]);

    $names = fn (string $query): array => $this->getJson(COHORTS."?{$query}")->assertOk()->json('data.*.name');

    expect($names('q=alph'))->toBe(['Alpha'])
        ->and($names('q=awka'))->toBe(['Alpha'])
        ->and($names('q=data sci'))->toBe(['Alpha'])
        ->and($names("filter[programme_id]={$data->id}"))->toBe(['Alpha'])
        ->and($names('filter[status]=draft'))->toBe(['Bravo'])
        ->and($names('filter[mode]=online_live'))->toBe(['Bravo'])
        ->and($names('filter[starts_from]=2027-03-01'))->toBe(['Bravo'])
        ->and($names('filter[starts_to]=2027-03-01'))->toBe(['Alpha']);

    foreach (['name', 'start_date', 'capacity', 'status', 'created_at'] as $sort) {
        $first = $sort === 'status' ? 'Bravo' : 'Alpha';

        expect($names("sort={$sort}")[0])->toBe($first, "sort={$sort}")
            ->and($names("sort=-{$sort}")[0])->not->toBe($first, "sort=-{$sort}");
    }
});

test('member and facilitator lists support search, filters and sorts', function (): void {
    actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();
    $ada = learnerIn($cohort, true, ['name' => 'Ada', 'email' => 'ada@example.com']);
    learnerIn($cohort, false, ['name' => 'Bola']);
    Enrolment::query()->whereKey($ada->id)->update(['created_at' => now()->subDay()]);

    $members = fn (string $query): array => $this->getJson(COHORTS."/{$cohort->id}/members?{$query}")->assertOk()->json('data.*.name');

    expect($members('q=ada@'))->toBe(['Ada'])
        ->and($members('filter[status]=awaiting_payment'))->toBe(['Bola'])
        ->and($members('sort=created_at'))->toBe(['Ada', 'Bola'])
        ->and($members('sort=status'))->toBe(['Ada', 'Bola'])
        ->and($members('sort=-status'))->toBe(['Bola', 'Ada'])
        ->and($members('sort=-activated_at')[0])->toBe('Ada');

    $zed = userWithRole('instructor', ['name' => 'Zed', 'email' => 'a-zed@example.com']);
    userWithRole('instructor', ['name' => 'Amy', 'email' => 'z-amy@example.com']);
    $this->postJson(COHORTS."/{$cohort->id}/facilitators", ['user_id' => $zed->id, 'role' => 'lead'])->assertOk();

    $facilitators = fn (string $query): array => $this->getJson("/api/v1/admin/facilitators?{$query}")->assertOk()->json('data.*.name');

    expect($facilitators(''))->toBe(['Amy', 'Zed'])
        ->and($facilitators('q=zed'))->toBe(['Zed'])
        ->and($facilitators("filter[cohort_id]={$cohort->id}"))->toBe(['Zed'])
        ->and($facilitators('sort=-name'))->toBe(['Zed', 'Amy'])
        ->and($facilitators('sort=email'))->toBe(['Zed', 'Amy'])
        ->and($facilitators('sort=created_at'))->toHaveCount(2);
});

test('a cohort can be created with an optional lead facilitator', function (): void {
    $actor = actingAsRole('super-admin');
    $instructor = userWithRole('instructor', ['name' => 'Ngozi']);
    $payload = [
        'programme_id' => Programme::factory()->create()->id,
        'name' => 'Cloud March',
        'mode' => 'hybrid',
        'capacity' => 25,
        'start_date' => '2027-03-01',
        'end_date' => '2027-06-30',
    ];

    $this->postJson(COHORTS, [...$payload, 'lead_facilitator_id' => userWithRole('student')->id])
        ->assertUnprocessable()->assertJsonValidationErrors('lead_facilitator_id');
    expect(Cohort::query()->count())->toBe(0);

    $this->postJson(COHORTS, [...$payload, 'lead_facilitator_id' => $instructor->id])
        ->assertCreated()
        ->assertJsonPath('data.facilitators.0.name', 'Ngozi')
        ->assertJsonPath('data.facilitators.0.role', 'lead');

    expect(auditCount('facilitator.assigned', $actor->id))->toBe(1);

    $this->postJson(COHORTS, [...$payload, 'name' => 'Cloud April', 'lead_facilitator_id' => null])
        ->assertCreated()->assertJsonCount(0, 'data.facilitators');

    actingAsUserWithPermission(['admin.access', 'cohorts.create']);
    $this->postJson(COHORTS, [...$payload, 'lead_facilitator_id' => $instructor->id])->assertForbidden();
});
