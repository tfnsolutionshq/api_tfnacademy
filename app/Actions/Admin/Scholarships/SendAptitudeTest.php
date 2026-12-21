<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ScholarshipTestInviteNotification;
use App\Support\Scholarships\AptitudeTestConfig;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Moves the scholarship application to assessment_pending and sends the test invite email.
 */
final class SendAptitudeTest
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly AptitudeTestConfig $config,
    ) {}

    public function handle(User $actor, Application $application): Application
    {
        if (! in_array($application->status, [
            ApplicationStatus::Submitted,
            ApplicationStatus::UnderReview,
        ], true)) {
            throw new UnprocessableEntityHttpException('The aptitude test can only be sent for submitted or under-review scholarship applications.');
        }

        // An applicant cannot take a test that has no questions, so it cannot be sent until staff have written it.
        if ($this->config->problems() !== []) {
            throw new UnprocessableEntityHttpException('Add questions to the aptitude test before sending it (see /admin/scholarship-test/questions).');
        }

        $application->loadMissing(['scholarship', 'scholarshipDetail', 'programme']);

        return DB::transaction(function () use ($actor, $application): Application {
            $application->update(['status' => ApplicationStatus::AssessmentPending]);

            $detail = $application->scholarshipDetail;
            if ($detail !== null) {
                $detail->update(['test_link_sent_at' => CarbonImmutable::now('UTC')]);
            }

            $this->audit->record(
                actor: $actor,
                action: 'scholarships.test_sent',
                target: $application,
                metadata: ['scholarship_id' => $application->scholarship_id],
                text: "Sent aptitude test invite to {$application->name}",
            );

            $durationMinutes = (int) (Setting::query()->where('key', 'scholarships.test_minutes')->value('value') ?? 45);
            $scholarship = $application->scholarship;

            if ($scholarship !== null) {
                $application->notify(new ScholarshipTestInviteNotification($application, $scholarship, $durationMinutes));
            }

            return $application->refresh();
        });
    }
}
