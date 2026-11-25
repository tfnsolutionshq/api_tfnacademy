<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ApplicationStatus;
use App\Enums\ScholarshipDecision;
use App\Models\Application;
use App\Models\User;
use App\Notifications\ScholarshipDeclinedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Declines a scholarship application. Can be called from submitted, under_review, or assessed.
 */
final class DeclineScholarship
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Application $application, ?string $note = null): Application
    {
        $declinableStatuses = [
            ApplicationStatus::Submitted,
            ApplicationStatus::UnderReview,
            ApplicationStatus::AssessmentPending,
            ApplicationStatus::Assessed,
        ];

        if (! in_array($application->status, $declinableStatuses, true)) {
            throw new UnprocessableEntityHttpException('This application cannot be declined in its current state.');
        }

        $application->loadMissing(['scholarship', 'scholarshipDetail', 'programme']);

        return DB::transaction(function () use ($actor, $application, $note): Application {
            $application->update(['status' => ApplicationStatus::Declined]);

            $detail = $application->scholarshipDetail;
            if ($detail !== null) {
                $detail->update([
                    'decision' => ScholarshipDecision::Declined,
                    'decided_at' => CarbonImmutable::now('UTC'),
                    'decided_by' => $actor->id,
                    'decision_note' => $note,
                ]);
            }

            $this->audit->record(
                actor: $actor,
                action: 'scholarships.declined',
                target: $application,
                metadata: [
                    'scholarship_id' => $application->scholarship_id,
                    'from_status' => $application->getOriginal('status'),
                ],
                text: "Declined scholarship application for {$application->name}",
            );

            $scholarship = $application->scholarship;
            if ($scholarship !== null) {
                $application->notify(new ScholarshipDeclinedNotification($application, $scholarship));
            }

            return $application->refresh();
        });
    }
}
