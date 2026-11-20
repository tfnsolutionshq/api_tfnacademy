<?php

declare(strict_types=1);

namespace App\Actions\Applications;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Exceptions\InvalidApplicationStatusTransitionException;
use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Enforces the allowed application status lifecycle transitions and persists updates atomically.
 */
final class TransitionApplicationStatus
{
    public function __construct(
        private readonly RecordAuditLog $auditLog,
    ) {}

    public function handle(
        Application $application,
        ApplicationStatus $to,
        ?User $actor = null,
        ?string $note = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Application {
        $from = $application->status;

        if (! $this->isAllowed($application->type, $from, $to)) {
            throw InvalidApplicationStatusTransitionException::forTransition(
                $application->type,
                $from,
                $to,
            );
        }

        return DB::transaction(function () use ($application, $from, $to, $actor, $note, $ipAddress, $userAgent): Application {
            $application->update([
                'status' => $to,
            ]);

            if ($actor !== null) {
                $this->auditLog->handle(
                    actor: $actor,
                    action: 'application.status_changed',
                    auditable: $application,
                    metadata: array_filter([
                        'from' => $from->value,
                        'to' => $to->value,
                        'note' => $note,
                    ], static fn (mixed $v): bool => $v !== null),
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            }

            return $application->refresh();
        });
    }

    public function isAllowed(
        ApplicationType $type,
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): bool {
        $allowed = match ($type) {
            ApplicationType::Paid => $this->paidTransitions(),
            ApplicationType::Scholarship => $this->scholarshipTransitions(),
        };

        return in_array($to, $allowed[$from->value] ?? [], true);
    }

    /**
     * @return array<string, list<ApplicationStatus>>
     */
    private function paidTransitions(): array
    {
        return [
            ApplicationStatus::Draft->value => [
                ApplicationStatus::Submitted,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::Submitted->value => [
                ApplicationStatus::UnderReview,
                ApplicationStatus::AwaitingPayment,
                ApplicationStatus::Rejected,
                ApplicationStatus::Withdrawn,
                ApplicationStatus::Expired,
            ],
            ApplicationStatus::UnderReview->value => [
                ApplicationStatus::AwaitingPayment,
                ApplicationStatus::Rejected,
                ApplicationStatus::Withdrawn,
                ApplicationStatus::Expired,
            ],
            ApplicationStatus::AwaitingPayment->value => [
                ApplicationStatus::Paid,
                ApplicationStatus::Expired,
                ApplicationStatus::Withdrawn,
                ApplicationStatus::Rejected,
            ],
            ApplicationStatus::Paid->value => [
                ApplicationStatus::Enrolled,
                ApplicationStatus::Withdrawn,
                ApplicationStatus::Rejected,
            ],
            ApplicationStatus::Enrolled->value => [],
            ApplicationStatus::Rejected->value => [],
            ApplicationStatus::Withdrawn->value => [],
            ApplicationStatus::Expired->value => [],
        ];
    }

    /**
     * @return array<string, list<ApplicationStatus>>
     */
    private function scholarshipTransitions(): array
    {
        return [
            ApplicationStatus::Draft->value => [
                ApplicationStatus::Submitted,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::Submitted->value => [
                ApplicationStatus::UnderReview,
                ApplicationStatus::AssessmentPending,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::UnderReview->value => [
                ApplicationStatus::AssessmentPending,
                ApplicationStatus::Declined,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::AssessmentPending->value => [
                ApplicationStatus::Assessed,
                ApplicationStatus::Declined,
                ApplicationStatus::Withdrawn,
                ApplicationStatus::Expired,
            ],
            ApplicationStatus::Assessed->value => [
                ApplicationStatus::Awarded,
                ApplicationStatus::Declined,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::Awarded->value => [
                ApplicationStatus::AwaitingPayment,
                ApplicationStatus::Paid,
                ApplicationStatus::Enrolled,
                ApplicationStatus::Withdrawn,
                ApplicationStatus::Expired,
            ],
            ApplicationStatus::AwaitingPayment->value => [
                ApplicationStatus::Paid,
                ApplicationStatus::Expired,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::Paid->value => [
                ApplicationStatus::Enrolled,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::Enrolled->value => [],
            ApplicationStatus::Declined->value => [],
            ApplicationStatus::Rejected->value => [],
            ApplicationStatus::Withdrawn->value => [],
            ApplicationStatus::Expired->value => [],
        ];
    }
}
