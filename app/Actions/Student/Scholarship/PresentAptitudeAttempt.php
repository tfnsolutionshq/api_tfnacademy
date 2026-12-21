<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Actions\Student\Quiz\QuizEngine;
use App\Enums\QuizAttemptStatus;
use App\Models\AptitudeAttempt;
use App\Models\AptitudeAttemptAnswer;

/**
 * The applicant's view of one attempt.
 *
 *  - While it is open: the questions and options in the order shown, and the answers saved so far. Never the correct
 *    answer or any "is correct" flag.
 *  - Time ran out, not marked yet: no questions, just the status.
 *  - Submitted: the result (score, pass mark, pass or fail). Never a per-question review.
 */
final class PresentAptitudeAttempt
{
    /**
     * @return array<string, mixed>
     */
    public function handle(AptitudeAttempt $attempt): array
    {
        $status = self::status($attempt);
        $data = [
            'id' => $attempt->id,
            'number' => $attempt->number,
            'status' => $status,
            'started_at' => $attempt->started_at->toIso8601String(),
            'expires_at' => $attempt->expires_at->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'seconds_left' => $status === 'in_progress' ? max(0, (int) now()->diffInSeconds($attempt->expires_at, false)) : 0,
            'question_count' => $attempt->question_count,
            'pass_mark' => $attempt->pass_mark,
            'questions' => null,
            'answered_count' => null,
            'result' => null,
        ];

        if ($status === 'in_progress') {
            /** @var array<string, int> $saved */
            $saved = AptitudeAttemptAnswer::query()
                ->where('aptitude_attempt_id', $attempt->id)
                ->get(['question_id', 'position'])
                ->mapWithKeys(static fn (AptitudeAttemptAnswer $answer): array => [$answer->question_id => (int) $answer->position])
                ->all();

            $data['questions'] = QuizEngine::open($attempt->snapshot, $saved);
            $data['answered_count'] = count($saved);
        }

        if ($attempt->status === QuizAttemptStatus::Submitted) {
            $data['result'] = [
                'score' => $attempt->score,
                'pass_mark' => $attempt->pass_mark,
                'passed' => $attempt->passed === true,
                'auto_submitted' => $attempt->auto_submitted,
            ];
        }

        return $data;
    }

    public static function status(AptitudeAttempt $attempt): string
    {
        if ($attempt->status === QuizAttemptStatus::Submitted) {
            return 'submitted';
        }

        return $attempt->expires_at->isFuture() ? 'in_progress' : 'expired';
    }
}
