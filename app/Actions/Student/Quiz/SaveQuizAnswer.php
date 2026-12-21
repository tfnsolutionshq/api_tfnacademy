<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use App\Enums\EnrolmentStatus;
use App\Enums\QuizAttemptStatus;
use App\Exceptions\QuizException;
use App\Models\Enrolment;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Autosave of one answer. It is saved on the server at once, so leaving and coming back restores progress.
 * Refused once the attempt is submitted or `expires_at` has passed (the clock is the server's, to the second).
 * The learner sends a position in the order they were shown; it must be one of that question's options.
 * Saving the same question again replaces the earlier answer. Not audited (autosave is the audit exception).
 */
final class SaveQuizAnswer
{
    /**
     * @throws QuizException
     */
    public function handle(Enrolment $enrolment, QuizAttempt $attempt, string $questionId, int $position): CarbonInterface
    {
        if ($enrolment->status !== EnrolmentStatus::Active) {
            throw new AccessDeniedHttpException('This course is read-only because your enrolment is no longer active.');
        }

        return DB::transaction(function () use ($attempt, $questionId, $position): CarbonInterface {
            // All saves for one attempt queue on this row, so two quick saves cannot overwrite each other.
            $locked = QuizAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== QuizAttemptStatus::InProgress) {
                throw QuizException::closed('This attempt has already been submitted.');
            }

            if (! $locked->expires_at->isFuture()) {
                throw QuizException::closed('Time is up for this attempt. Your saved answers will be marked.');
            }

            QuizEngine::assertAnswerable($locked->snapshot, $questionId, $position);

            $now = now();
            $existing = QuizAttemptAnswer::query()->where('quiz_attempt_id', $locked->id)->where('question_id', $questionId)->first();

            if ($existing instanceof QuizAttemptAnswer) {
                $existing->update(['position' => $position, 'answered_at' => $now]);
            } else {
                QuizAttemptAnswer::query()->create([
                    'quiz_attempt_id' => $locked->id,
                    'question_id' => $questionId,
                    'position' => $position,
                    'answered_at' => $now,
                ]);
            }

            return $now;
        }, 3);
    }
}
