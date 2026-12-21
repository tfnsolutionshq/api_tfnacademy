<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\QuizAttemptStatus;
use App\Events\QuizPassed;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\User;

/**
 * Grades an attempt from what the server stored: the snapshot (with the correct answers) against the saved answers.
 * The attempt must already be locked and still in progress; the callers ({@see SubmitQuizAttempt}) check that.
 * An unanswered question is wrong. Nothing the client sends at submit time is used.
 */
final class GradeQuizAttempt
{
    public function __construct(private readonly RecordAuditLog $audit) {}

    public function handle(QuizAttempt $attempt, bool $auto, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): QuizAttempt
    {
        /** @var array<string, int> $saved */
        $saved = QuizAttemptAnswer::query()
            ->where('quiz_attempt_id', $attempt->id)
            ->get(['question_id', 'position'])
            ->mapWithKeys(static fn (QuizAttemptAnswer $answer): array => [$answer->question_id => (int) $answer->position])
            ->all();

        ['total' => $total, 'correct' => $correct, 'percent' => $percent, 'passed' => $passed] = QuizEngine::mark($attempt->snapshot, $saved, $attempt->pass_percent);

        $attempt->update([
            'status' => QuizAttemptStatus::Submitted,
            'submitted_at' => now(),
            'auto_submitted' => $auto,
            'question_count' => $total,
            'correct_count' => $correct,
            'percent' => number_format($percent, 2, '.', ''),
            'passed' => $passed,
        ]);

        // Never the answers: only the outcome.
        $this->audit->handle(
            $auto ? null : $actor,
            $auto ? 'learn.quiz_auto_submitted' : 'learn.quiz_submitted',
            $attempt,
            ['item_id' => $attempt->module_item_id, 'enrolment_id' => $attempt->enrolment_id, 'number' => $attempt->number, 'percent' => $percent, 'passed' => $passed],
            $ip,
            $userAgent,
        );

        if ($passed) {
            QuizPassed::dispatch($attempt->enrolment_id, $attempt->module_item_id, $attempt->id, $percent);
        }

        return $attempt;
    }
}
