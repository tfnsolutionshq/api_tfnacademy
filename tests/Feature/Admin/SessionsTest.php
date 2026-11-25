<?php

declare(strict_types=1);

use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\SessionAttendance;

function sessionsUrl(Cohort $cohort, ?ClassSession $session = null): string
{
    return "/api/v1/admin/cohorts/{$cohort->id}/sessions".($session !== null ? "/{$session->id}" : '');
}

test('sessions are scheduled, updated and deleted, with times stored in UTC', function (): void {
    $actor = actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();

    $this->postJson(sessionsUrl($cohort), [
        'title' => 'Kickoff', 'starts_at' => '2027-01-10T10:00:00+01:00', 'ends_at' => '2027-01-10T09:00:00+01:00', 'mode' => 'online',
    ])->assertUnprocessable()->assertJsonValidationErrors(['ends_at', 'link']);

    $response = $this->postJson(sessionsUrl($cohort), [
        'title' => 'Kickoff', 'starts_at' => '2027-01-10T10:00:00+01:00', 'ends_at' => '2027-01-10T12:00:00+01:00',
        'mode' => 'in_person', 'location' => 'Lab',
    ])->assertCreated()->assertJsonPath('data.starts_at', '2027-01-10T09:00:00+00:00');

    $session = ClassSession::query()->findOrFail($response->json('data.id'));

    $this->patchJson(sessionsUrl($cohort, $session), ['title' => 'Welcome'])->assertOk()->assertJsonPath('data.title', 'Welcome');
    $this->patchJson(sessionsUrl($cohort, $session), ['mode' => 'online'])->assertUnprocessable()->assertJsonValidationErrors(['link']);
    $this->getJson(sessionsUrl(Cohort::factory()->create(), $session))->assertNotFound();
    $this->deleteJson(sessionsUrl($cohort, $session))->assertNoContent();

    expect(auditCount('session.created', $actor->id))->toBe(1)
        ->and(auditCount('session.updated'))->toBe(1)
        ->and(auditCount('session.deleted'))->toBe(1);
});

test('attendance is recorded for started sessions and members only', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create();
    $member = Enrolment::factory()->create(['cohort_id' => $cohort->id]);
    $outsider = Enrolment::factory()->create(['cohort_id' => Cohort::factory()->create()->id]);
    $past = ClassSession::factory()->past()->create(['cohort_id' => $cohort->id]);
    $future = ClassSession::factory()->create(['cohort_id' => $cohort->id]);
    $body = ['attendance' => [['enrolment_id' => $member->id, 'present' => true]]];

    $this->putJson(sessionsUrl($cohort, $future).'/attendance', $body)->assertConflict();
    $this->putJson(sessionsUrl($cohort, $past).'/attendance', ['attendance' => [['enrolment_id' => $outsider->id, 'present' => true]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['attendance.0.enrolment_id']);

    $this->putJson(sessionsUrl($cohort, $past).'/attendance', $body)->assertOk()->assertJsonPath('data.attendance.0.present', true);
    $this->putJson(sessionsUrl($cohort, $past).'/attendance', $body)->assertOk();

    expect(SessionAttendance::query()->count())->toBe(1)
        ->and(auditCount('session.attendance_recorded'))->toBe(1);

    $this->deleteJson(sessionsUrl($cohort, $past))->assertForbidden();
    actingAsRole('super-admin');
    $this->deleteJson(sessionsUrl($cohort, $past))->assertConflict();
});

test('the session list supports search, every filter and every sort', function (): void {
    actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();
    $first = ClassSession::factory()->create([
        'cohort_id' => $cohort->id, 'title' => 'Beta', 'location' => 'Lab',
        'starts_at' => '2027-01-01 09:00:00', 'ends_at' => '2027-01-01 10:00:00',
    ]);
    ClassSession::factory()->create([
        'cohort_id' => $cohort->id, 'title' => 'Alpha', 'mode' => 'online', 'location' => null, 'link' => 'https://example.com/x',
        'starts_at' => '2027-02-01 09:00:00', 'ends_at' => '2027-02-01 10:00:00',
    ]);
    ClassSession::query()->whereKey($first->id)->update(['created_at' => now()->subDay()]);

    $titles = fn (string $query): array => $this->getJson(sessionsUrl($cohort)."?{$query}")->assertOk()->json('data.*.title');

    expect($titles(''))->toBe(['Beta', 'Alpha'])
        ->and($titles('q=alph'))->toBe(['Alpha'])
        ->and($titles('q=lab'))->toBe(['Beta'])
        ->and($titles('filter[mode]=online'))->toBe(['Alpha'])
        ->and($titles('filter[from]=2027-01-15'))->toBe(['Alpha'])
        ->and($titles('filter[to]=2027-01-15'))->toBe(['Beta'])
        ->and($titles('sort=-starts_at'))->toBe(['Alpha', 'Beta'])
        ->and($titles('sort=title'))->toBe(['Alpha', 'Beta'])
        ->and($titles('sort=created_at'))->toBe(['Beta', 'Alpha']);
});
