<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Actions\Audit\RecordAuditLog;
use App\Actions\Student\Quiz\QuizEngine;
use App\Enums\ApplicationStatus;
use App\Enums\QuizAttemptStatus;
use App\Exceptions\AptitudeTestException;
use App\Models\Application;
use App\Models\AptitudeAttempt;
use App\Models\AptitudeQuestion;
use App\Models\User;
use App\Support\Scholarships\AptitudeTestConfig;
use Illuminate\Support\Facades\DB;

/**
 * Starts the aptitude test, or resumes the one that is running.
 *
 * Available only while staff have sent the test (application "awaiting test") and it is ready. The deadline is the
 * server's: start + the configured minutes. Starts for one application are serialised on its row, so attempt numbers
 * and the attempt limit hold under double clicks. An attempt whose time ran out is closed first, with the same grading
 * action as the scheduler and a submit, and the start then re-checks (it may have settled the test).
 */
final class StartAptitudeAttempt
{
    public function __construct(
        private readonly RecordAuditLog $audit,
        private readonly AptitudeTestConfig $config,
        private readonly GradeAptitudeAttempt $grade,
    ) {}

    /**
     * @return array{attempt: AptitudeAttempt, created: bool}
     *
     * @throws AptitudeTestException
     */
    public function handle(Application $application, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): array
    {
        $this->assertAvailable($application);

        $result = DB::transaction(function () use ($application, $actor, $ip, $userAgent): array|AptitudeTestException {
            // The row exists, so this is a plain row lock (no gap lock): one start at a time per application.
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->with('scholarshipDetail')->firstOrFail();

            if ($locked->status !== ApplicationStatus::AssessmentPending) {
                return AptitudeTestException::notAvailable();
            }

            $open = AptitudeAttempt::query()
                ->where('application_id', $locked->id)
                ->where('status', QuizAttemptStatus::InProgress->value)
                ->first();

            if ($open instanceof AptitudeAttempt) {
                if ($open->expires_at->isFuture()) {
                    return ['attempt' => $open, 'created' => false];
                }

                $expired = AptitudeAttempt::query()->whereKey($open->id)->lockForUpdate()->firstOrFail();

                if ($expired->status === QuizAttemptStatus::InProgress) {
                    $this->grade->handle($locked, $expired, true);
                }

                // Closing it may have settled the test (passed, or the last attempt).
                if ($locked->refresh()->status !== ApplicationStatus::AssessmentPending) {
                    return AptitudeTestException::notAvailable();
                }
            }

            $used = AptitudeAttempt::query()->where('application_id', $locked->id)->count();

            if ($used >= $this->config->attempts()) {
                return AptitudeTestException::noAttemptsLeft();
            }

            $questions = $this->config->questions();

            if ($this->config->problems() !== []) {
                return AptitudeTestException::notReady();
            }

            $now = now();
            $attempt = AptitudeAttempt::query()->create([
                'application_id' => $locked->id,
                'number' => $used === 0 ? 1 : ((int) AptitudeAttempt::query()->where('application_id', $locked->id)->max('number')) + 1,
                'status' => QuizAttemptStatus::InProgress,
                'started_at' => $now,
                'expires_at' => $now->copy()->addMinutes($this->config->minutes()),
                'snapshot' => ['questions' => $questions->map(static fn (AptitudeQuestion $question): array => QuizEngine::shuffled($question->id, $question->prompt, $question->options, $question->correct_index, null))->values()->all()],
                'question_count' => $questions->count(),
                'pass_mark' => $this->config->passMark(),
            ]);

            $this->audit->handle($actor, 'scholarships.test_started', $locked, ['number' => $attempt->number], $ip, $userAgent, text: 'Aptitude test started');

            return ['attempt' => $attempt, 'created' => true];
        }, 3);

        // Refused only after the transaction has committed, so closing an expired attempt is kept, not rolled back.
        if ($result instanceof AptitudeTestException) {
            throw $result;
        }

        return $result;
    }

    /**
     * Quick refusal before taking any lock; the locked check inside the transaction is the one that counts.
     */
    private function assertAvailable(Application $application): void
    {
        if ($application->status !== ApplicationStatus::AssessmentPending) {
            throw AptitudeTestException::notAvailable();
        }
    }
}
