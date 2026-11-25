<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Records the aptitude test score, snapshots the current pass mark, and transitions to Assessed.
 * Pass mark is snapshotted so later edits do not change old results.
 */
final class RecordTestScore
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Application $application, int $score): Application
    {
        if ($application->status !== ApplicationStatus::AssessmentPending) {
            throw new UnprocessableEntityHttpException('A test score can only be recorded for applications in the "awaiting test" state.');
        }

        if ($score < 0 || $score > 100) {
            throw new UnprocessableEntityHttpException('Test score must be between 0 and 100.');
        }

        $passMark = (int) (Setting::query()->where('key', 'scholarships.test_pass_mark')->value('value') ?? 70);

        return DB::transaction(function () use ($actor, $application, $score, $passMark): Application {
            $application->update(['status' => ApplicationStatus::Assessed]);

            $detail = $application->scholarshipDetail;
            if ($detail !== null) {
                $detail->update([
                    'test_score' => $score,
                    'test_pass_mark' => $passMark,
                    'test_recorded_at' => CarbonImmutable::now('UTC'),
                ]);
            }

            $passed = $score >= $passMark;

            $this->audit->record(
                actor: $actor,
                action: 'scholarships.score_recorded',
                target: $application,
                metadata: [
                    'score' => $score,
                    'pass_mark' => $passMark,
                    'passed' => $passed,
                ],
                text: sprintf(
                    'Recorded test score %d/%d for %s (%s)',
                    $score,
                    $passMark,
                    $application->name,
                    $passed ? 'passed' : 'failed',
                ),
            );

            return $application->refresh();
        });
    }
}
