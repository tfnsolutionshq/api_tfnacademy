<?php

declare(strict_types=1);

use App\Actions\Applications\TransitionApplicationStatus;
use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Exceptions\InvalidApplicationStatusTransitionException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('paid application allows valid status lifecycle transitions', function (): void {
    $application = Application::factory()->create([
        'type' => ApplicationType::Paid,
        'status' => ApplicationStatus::Submitted,
    ]);

    $actor = User::factory()->create();
    $action = app(TransitionApplicationStatus::class);

    $application = $action->handle($application, ApplicationStatus::AwaitingPayment, $actor, 'Ready for payment');
    expect($application->status)->toBe(ApplicationStatus::AwaitingPayment);

    $application = $action->handle($application, ApplicationStatus::Paid, $actor);
    expect($application->status)->toBe(ApplicationStatus::Paid);

    $application = $action->handle($application, ApplicationStatus::Enrolled, $actor);
    expect($application->status)->toBe(ApplicationStatus::Enrolled);

    expect(AuditLog::query()->where('auditable_id', $application->id)->count())->toBe(3);
});

test('scholarship application allows valid status lifecycle transitions', function (): void {
    $application = Application::factory()->scholarship()->create([
        'status' => ApplicationStatus::Submitted,
    ]);

    $action = app(TransitionApplicationStatus::class);

    $application = $action->handle($application, ApplicationStatus::UnderReview);
    $application = $action->handle($application, ApplicationStatus::AssessmentPending);
    $application = $action->handle($application, ApplicationStatus::Assessed);
    $application = $action->handle($application, ApplicationStatus::Awarded);
    $application = $action->handle($application, ApplicationStatus::Enrolled);

    expect($application->status)->toBe(ApplicationStatus::Enrolled);
});

test('invalid status transitions throw InvalidApplicationStatusTransitionException', function (
    ApplicationType $type,
    ApplicationStatus $from,
    ApplicationStatus $to,
): void {
    $application = Application::factory()->create([
        'type' => $type,
        'status' => $from,
    ]);

    $action = app(TransitionApplicationStatus::class);

    expect(fn () => $action->handle($application, $to))
        ->toThrow(InvalidApplicationStatusTransitionException::class);

    expect($application->fresh()?->status)->toBe($from);
})->with([
    'paid cannot jump submitted -> paid' => [ApplicationType::Paid, ApplicationStatus::Submitted, ApplicationStatus::Paid],
    'paid cannot jump submitted -> enrolled' => [ApplicationType::Paid, ApplicationStatus::Submitted, ApplicationStatus::Enrolled],
    'paid cannot go backwards paid -> awaiting_payment' => [ApplicationType::Paid, ApplicationStatus::Paid, ApplicationStatus::AwaitingPayment],
    'paid cannot leave terminal enrolled' => [ApplicationType::Paid, ApplicationStatus::Enrolled, ApplicationStatus::Submitted],
    'paid cannot self-transition' => [ApplicationType::Paid, ApplicationStatus::Submitted, ApplicationStatus::Submitted],
    'paid cannot transition to scholarship awarded' => [ApplicationType::Paid, ApplicationStatus::Submitted, ApplicationStatus::Awarded],
    'scholarship cannot jump submitted -> awarded' => [ApplicationType::Scholarship, ApplicationStatus::Submitted, ApplicationStatus::Awarded],
    'scholarship cannot jump submitted -> declined' => [ApplicationType::Scholarship, ApplicationStatus::Submitted, ApplicationStatus::Declined],
    'scholarship cannot leave terminal declined' => [ApplicationType::Scholarship, ApplicationStatus::Declined, ApplicationStatus::Awarded],
    'scholarship cannot transition awaiting_payment -> assessment_pending' => [ApplicationType::Scholarship, ApplicationStatus::AwaitingPayment, ApplicationStatus::AssessmentPending],
]);
