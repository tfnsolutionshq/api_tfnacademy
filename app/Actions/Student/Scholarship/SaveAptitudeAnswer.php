<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Actions\Student\Quiz\QuizEngine;
use App\Enums\ApplicationStatus;
use App\Enums\QuizAttemptStatus;
use App\Exceptions\AptitudeTestException;
use App\Models\Application;
use App\Models\AptitudeAttempt;
use App\Models\AptitudeAttemptAnswer;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Autosave of one answer, saved on the server at once. Refused once the attempt is submitted, `expires_at` has passed
 * (the clock is the server's, to the second) or staff have moved the application on. The applicant sends a position in
 * the order they were shown; it must be one of that question's options. Saving a question again replaces the earlier
 * answer. Not audited (autosave is the audit exception).
 */
final class SaveAptitudeAnswer
{
    /**
     * @throws AptitudeTestException
     */
    public function handle(AptitudeAttempt $attempt, string $questionId, int $position): CarbonInterface
    {
        return DB::transaction(function () use ($attempt, $questionId, $position): CarbonInterface {
            // All saves for one attempt queue on this row, so two quick saves cannot overwrite each other.
            $locked = AptitudeAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== QuizAttemptStatus::InProgress) {
                throw AptitudeTestException::closed('This attempt has already been submitted.');
            }

            if (! $locked->expires_at->isFuture()) {
                throw AptitudeTestException::closed('Time is up for this attempt. Your saved answers will be marked.');
            }

            if (Application::query()->whereKey($locked->application_id)->value('status') !== ApplicationStatus::AssessmentPending) {
                throw AptitudeTestException::closed('The test is no longer open for this application.');
            }

            QuizEngine::assertAnswerable($locked->snapshot, $questionId, $position);

            $now = now();
            $existing = AptitudeAttemptAnswer::query()->where('aptitude_attempt_id', $locked->id)->where('question_id', $questionId)->first();

            if ($existing instanceof AptitudeAttemptAnswer) {
                $existing->update(['position' => $position, 'answered_at' => $now]);
            } else {
                AptitudeAttemptAnswer::query()->create([
                    'aptitude_attempt_id' => $locked->id,
                    'question_id' => $questionId,
                    'position' => $position,
                    'answered_at' => $now,
                ]);
            }

            return $now;
        }, 3);
    }
}
