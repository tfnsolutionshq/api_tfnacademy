<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use App\Enums\EnrolmentStatus;
use App\Enums\QuizAttemptStatus;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Illuminate\Support\Collection;

/**
 * What a learner may know about a quiz before and between attempts: the rules, their own attempts and what they can do
 * next. Never questions, options or answers. Attempts are read without the snapshot column.
 */
final class QuizSummary
{
    /** The attempt columns that are safe to read for lists (everything but the snapshot). */
    public const ATTEMPT_COLUMNS = ['id', 'enrolment_id', 'module_item_id', 'number', 'status', 'started_at', 'expires_at', 'submitted_at', 'question_count', 'correct_count', 'percent', 'pass_percent', 'passed'];

    /**
     * @return array<string, mixed>
     */
    public function handle(Enrolment $enrolment, ModuleItem $item): array
    {
        /** @var Collection<int, QuizAttempt> $attempts */
        $attempts = QuizAttempt::query()
            ->where('enrolment_id', $enrolment->id)
            ->where('module_item_id', $item->id)
            ->orderBy('number')
            ->get(self::ATTEMPT_COLUMNS);

        $questionCount = QuizQuestion::query()->where('module_item_id', $item->id)->count();
        $passed = $attempts->contains(static fn (QuizAttempt $attempt): bool => $attempt->passed === true);
        $left = self::attemptsLeft($item, $attempts->count());
        $open = $attempts->first(static fn (QuizAttempt $attempt): bool => $attempt->isOpen());
        $best = $attempts->where('status', QuizAttemptStatus::Submitted)->max(static fn (QuizAttempt $attempt): float => (float) $attempt->percent);

        return [
            'question_count' => $questionCount,
            'time_limit_minutes' => $item->time_limit_minutes,
            'pass_percent' => $item->pass_percent,
            'max_attempts' => $item->max_attempts,
            'allow_review' => $item->allow_review,
            'attempts_used' => $attempts->count(),
            'attempts_left' => $left,
            'passed' => $passed,
            'best_percent' => $best === null ? null : round((float) $best, 2),
            'in_progress_attempt' => $open === null ? null : ['id' => $open->id, 'started_at' => $open->started_at->toIso8601String(), 'expires_at' => $open->expires_at->toIso8601String()],
            'can_start' => $enrolment->status === EnrolmentStatus::Active && ! $passed && $questionCount > 0
                && ($open !== null || $left === null || $left > 0),
            'attempts' => $attempts->map(static fn (QuizAttempt $attempt): array => [
                'id' => $attempt->id,
                'number' => $attempt->number,
                'status' => self::status($attempt),
                'submitted_at' => $attempt->submitted_at?->toIso8601String(),
                'percent' => $attempt->percent === null ? null : (float) $attempt->percent,
                'passed' => $attempt->passed,
            ])->values()->all(),
        ];
    }

    /**
     * Attempts still allowed: null when unlimited.
     */
    public static function attemptsLeft(ModuleItem $item, int $used): ?int
    {
        return $item->max_attempts === null ? null : max(0, $item->max_attempts - $used);
    }

    /**
     * `in_progress`, `expired` (time ran out, not marked yet) or `submitted`.
     */
    public static function status(QuizAttempt $attempt): string
    {
        if ($attempt->status === QuizAttemptStatus::Submitted) {
            return 'submitted';
        }

        return $attempt->expires_at->isFuture() ? 'in_progress' : 'expired';
    }
}
