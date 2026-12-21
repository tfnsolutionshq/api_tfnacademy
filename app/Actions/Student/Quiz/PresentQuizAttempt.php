<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use App\Enums\QuizAttemptStatus;
use App\Models\ModuleItem;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;

/**
 * The learner's view of one attempt.
 *
 *  - While it is open: the questions and options in the order they were shown, and the answers saved so far. Never the
 *    correct answer, an explanation or any "is correct" flag.
 *  - Time ran out, not marked yet: no questions, just the status.
 *  - Submitted: the result. Per-question review (correct answers) only when the quiz allows it AND the learner has
 *    passed or used every attempt, so a retry is never a lookup.
 */
final class PresentQuizAttempt
{
    /**
     * @return array<string, mixed>
     */
    public function handle(QuizAttempt $attempt, ModuleItem $item): array
    {
        $status = QuizSummary::status($attempt);
        $data = [
            'id' => $attempt->id,
            'item_id' => $item->id,
            'title' => $item->title,
            'number' => $attempt->number,
            'status' => $status,
            'started_at' => $attempt->started_at->toIso8601String(),
            'expires_at' => $attempt->expires_at->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'seconds_left' => $status === 'in_progress' ? max(0, (int) now()->diffInSeconds($attempt->expires_at, false)) : 0,
            'question_count' => $attempt->question_count,
            'pass_percent' => $attempt->pass_percent,
            'questions' => null,
            'answered_count' => null,
            'result' => null,
        ];

        if ($status === 'in_progress') {
            /** @var array<string, int> $saved */
            $saved = $this->saved($attempt);

            $data['questions'] = QuizEngine::open($attempt->snapshot, $saved);
            $data['answered_count'] = count($saved);
        }

        if ($attempt->status === QuizAttemptStatus::Submitted) {
            $data['result'] = $this->result($attempt, $item);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function result(QuizAttempt $attempt, ModuleItem $item): array
    {
        $used = QuizAttempt::query()->where('enrolment_id', $attempt->enrolment_id)->where('module_item_id', $attempt->module_item_id)->count();
        $passedAny = QuizAttempt::query()->where('enrolment_id', $attempt->enrolment_id)->where('module_item_id', $attempt->module_item_id)->where('passed', true)->exists();
        $left = QuizSummary::attemptsLeft($item, $used);
        $reviewAvailable = $item->allow_review && ($passedAny || $left === 0);

        return [
            'correct' => $attempt->correct_count,
            'total' => $attempt->question_count,
            'percent' => $attempt->percent === null ? null : (float) $attempt->percent,
            'pass_percent' => $attempt->pass_percent,
            'passed' => $attempt->passed === true,
            'auto_submitted' => $attempt->auto_submitted,
            'attempts_used' => $used,
            'attempts_left' => $passedAny ? 0 : $left,
            'review_available' => $reviewAvailable,
            'review' => $reviewAvailable ? $this->review($attempt) : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function review(QuizAttempt $attempt): array
    {
        $saved = $this->saved($attempt);

        return array_map(static fn (array $question): array => [
            'id' => $question['id'],
            'prompt' => $question['prompt'],
            'options' => $question['options'],
            'selected' => $saved[$question['id']] ?? null,
            'correct' => $question['correct_position'],
            'is_correct' => ($saved[$question['id']] ?? null) === $question['correct_position'],
            'explanation' => $question['explanation'],
        ], $attempt->snapshot['questions']);
    }

    /**
     * @return array<string, int>
     */
    private function saved(QuizAttempt $attempt): array
    {
        return QuizAttemptAnswer::query()
            ->where('quiz_attempt_id', $attempt->id)
            ->get(['question_id', 'position'])
            ->mapWithKeys(static fn (QuizAttemptAnswer $answer): array => [$answer->question_id => (int) $answer->position])
            ->all();
    }
}
