<?php

declare(strict_types=1);

use App\Actions\Payments\MarkPaymentPaid;
use App\Actions\Payments\ReleaseSeat;
use App\Actions\Payments\ReserveSeat;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\Role;
use Database\Seeders\AdminCohortPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function applicantFor(Cohort $cohort): Application
{
    return Application::factory()->create([
        'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'status' => ApplicationStatus::AwaitingPayment,
    ]);
}

test('enrolments follow the live hold, payment and release paths', function (): void {
    Notification::fake();
    Storage::fake('local');
    $cohort = Cohort::factory()->create();
    $application = applicantFor($cohort);
    $payment = Payment::factory()->create(['application_id' => $application->id, 'status' => PaymentStatus::Pending]);

    app(ReserveSeat::class)->handle($cohort, $application, $payment);
    $enrolment = Enrolment::query()->where('application_id', $application->id)->firstOrFail();
    expect($enrolment->status)->toBe(EnrolmentStatus::AwaitingPayment)->and($enrolment->cohort_id)->toBe($cohort->id);

    app(MarkPaymentPaid::class)->handle($payment);
    expect($enrolment->refresh()->status)->toBe(EnrolmentStatus::Active)
        ->and($enrolment->activated_at)->not->toBeNull();

    $other = applicantFor($cohort);
    $hold = app(ReserveSeat::class)->handle($cohort->refresh(), $other);
    app(ReleaseSeat::class)->handle($hold);

    $released = Enrolment::query()->where('application_id', $other->id)->firstOrFail();
    expect($released->status)->toBe(EnrolmentStatus::AwaitingPayment)->and($released->cohort_id)->toBeNull();
});

test('a failing enrolment sync never breaks seat reservation', function (): void {
    $cohort = Cohort::factory()->create();
    Enrolment::creating(static fn () => throw new RuntimeException('boom'));

    app(ReserveSeat::class)->handle($cohort, applicantFor($cohort));

    expect($cohort->refresh()->seats_reserved)->toBe(1)
        ->and(Enrolment::query()->count())->toBe(0);

    Enrolment::flushEventListeners();
});

test('backfill reports in dry run, creates once and is idempotent', function (): void {
    $cohort = Cohort::factory()->create();
    app(ReserveSeat::class)->handle($cohort, applicantFor($cohort));
    Application::factory()->create(['status' => ApplicationStatus::Paid]);
    Application::factory()->create();
    Enrolment::query()->delete();

    $this->artisan('enrolments:backfill', ['--dry-run' => true])
        ->expectsOutputToContain('[dry run] Enrolments: 2 created')->assertSuccessful();
    expect(Enrolment::query()->count())->toBe(0);

    $this->artisan('enrolments:backfill')->expectsOutputToContain('2 created')->assertSuccessful();
    $this->artisan('enrolments:backfill')->expectsOutputToContain('0 created, 0 updated, 2 unchanged')->assertSuccessful();

    expect(Enrolment::query()->pluck('status')->map->value->sort()->values()->all())->toBe(['awaiting_payment', 'paid']);
});

test('the permission grant is additive and repeatable', function (): void {
    seedRolesAndPermissions();
    $role = Role::query()->where('name', 'admissions-officer')->firstOrFail();
    $role->syncPermissions(['admin.access', 'contact-messages.view']);

    AdminCohortPermissionsSeeder::grant();
    AdminCohortPermissionsSeeder::grant();

    $held = $role->refresh()->permissions->pluck('name');
    expect($held)->toContain('contact-messages.view', 'cohorts.create', 'sessions.record-attendance')
        ->and($held)->not->toContain('sessions.delete', 'programmes.update');
});
