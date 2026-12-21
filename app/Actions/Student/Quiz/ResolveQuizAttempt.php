<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use App\Actions\Student\Learn\LearningCatalogue;
use App\Actions\Student\Shared\OwnRecords;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Finds an attempt through the learner's own enrolments, never from the id alone. Someone else's attempt, an attempt
 * of a quiz that is no longer published or visible, and an unknown id are all the same 404.
 */
final class ResolveQuizAttempt
{
    public function __construct(
        private readonly OwnRecords $own,
        private readonly LearningCatalogue $catalogue,
    ) {}

    /**
     * @return array{attempt: QuizAttempt, item: ModuleItem, enrolment: Enrolment}
     *
     * @throws ModelNotFoundException<QuizAttempt>
     */
    public function handle(User $student, string $attemptId): array
    {
        $enrolments = $this->own->enrolments($student)
            ->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
            ->whereNotNull('cohort_id')
            ->with(['cohort', 'application'])
            ->get();

        $attempt = QuizAttempt::query()
            ->whereKey($attemptId)
            ->whereIn('enrolment_id', $enrolments->pluck('id')->all())
            ->first();

        $enrolment = $attempt === null ? null : $enrolments->firstWhere('id', $attempt->enrolment_id);
        $item = $attempt === null || ! $enrolment instanceof Enrolment ? null : $this->catalogue->findItem($enrolment, $attempt->module_item_id);

        if (! $attempt instanceof QuizAttempt || ! $enrolment instanceof Enrolment || ! $item instanceof ModuleItem) {
            throw (new ModelNotFoundException)->setModel(QuizAttempt::class, [$attemptId]);
        }

        return ['attempt' => $attempt, 'item' => $item, 'enrolment' => $enrolment];
    }
}
