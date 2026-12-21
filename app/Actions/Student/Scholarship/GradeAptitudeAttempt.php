<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Actions\Audit\RecordAuditLog;
use App\Actions\Student\Quiz\QuizEngine;
use App\Enums\ApplicationStatus;
use App\Enums\QuizAttemptStatus;
use App\Models\Application;
use App\Models\AptitudeAttempt;
use App\Models\AptitudeAttemptAnswer;
use App\Models\User;
use App\Support\Scholarships\AptitudeTestConfig;
use Carbon\CarbonImmutable;

/**
 * Grades an attempt from what the server stored (the snapshot against the saved answers) and, when that settles the
 * test, records the result on the application exactly as the admin "record score" action does: the whole-number score,
 * the pass mark in force, the time, and the status `assessed`. It never awards anything.
 *
 * The caller has locked the application row and then the attempt row (always in that order) and checked the attempt is
 * still in progress. A failed try with attempts left leaves the application awaiting the test.
 */
final class GradeAptitudeAttempt
{
    public function __construct(
        private readonly RecordAuditLog $audit,
        private readonly AptitudeTestConfig $config,
    ) {}

    public function handle(Application $application, AptitudeAttempt $attempt, bool $auto, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): AptitudeAttempt
    {
        /** @var array<string, int> $saved */
        $saved = AptitudeAttemptAnswer::query()
            ->where('aptitude_attempt_id', $attempt->id)
            ->get(['question_id', 'position'])
            ->mapWithKeys(static fn (AptitudeAttemptAnswer $answer): array => [$answer->question_id => (int) $answer->position])
            ->all();

        ['total' => $total, 'correct' => $correct, 'passed' => $passed] = QuizEngine::mark($attempt->snapshot, $saved, $attempt->pass_mark);
        // Rounded down, so a score never claims more than was earned and agrees with the pass check above.
        $score = $total === 0 ? 0 : intdiv($correct * 100, $total);

        $attempt->update([
            'status' => QuizAttemptStatus::Submitted,
            'submitted_at' => now(),
            'auto_submitted' => $auto,
            'question_count' => $total,
            'correct_count' => $correct,
            'score' => $score,
            'passed' => $passed,
        ]);

        $recorded = $this->settle($application, $attempt, $passed);

        // Never the answers: only the outcome.
        $this->audit->handle(
            $auto ? null : $actor,
            $auto ? 'scholarships.test_auto_submitted' : 'scholarships.test_submitted',
            $application,
            ['number' => $attempt->number, 'score' => $score, 'pass_mark' => $attempt->pass_mark, 'passed' => $passed, 'recorded' => $recorded],
            $ip,
            $userAgent,
            text: 'Aptitude test '.($auto ? 'closed when time ran out' : 'submitted').": {$score}% ({$attempt->pass_mark}% to pass)",
        );

        return $attempt;
    }

    /**
     * Records the result on the application when the test is settled: passed, or no attempts left. If staff already
     * moved the application on (recorded a score, declined), their decision stands and nothing is changed.
     */
    private function settle(Application $application, AptitudeAttempt $attempt, bool $passed): bool
    {
        if ($application->status !== ApplicationStatus::AssessmentPending) {
            return false;
        }

        $attempts = AptitudeAttempt::query()->where('application_id', $application->id)->where('status', QuizAttemptStatus::Submitted->value);

        if (! $passed && (clone $attempts)->count() < $this->config->attempts()) {
            return false;
        }

        $best = (int) (clone $attempts)->max('score');
        $detail = $application->scholarshipDetail;

        $detail?->update([
            'test_score' => $best,
            'test_pass_mark' => $attempt->pass_mark,
            'test_recorded_at' => CarbonImmutable::now('UTC'),
        ]);
        $application->update(['status' => ApplicationStatus::Assessed]);

        return true;
    }
}
