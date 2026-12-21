<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\Student\Points\AwardPoints;
use App\Actions\Student\Streak\RecordLearningActivity;
use App\Enums\PointSource;
use App\Enums\QuizAttemptStatus;
use App\Enums\SubmissionStatus;
use App\Models\AssignmentSubmission;
use App\Models\Enrolment;
use App\Models\ItemCompletion;
use App\Models\QuizAttempt;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Turns learning actions into points and streak days, without touching the actions themselves.
 *
 *  - an item ticked off (video or document): points + streak day;
 *  - an assignment submitted for the first time: streak day; later graded by staff: points (no streak: staff's action);
 *  - a quiz attempt the learner submitted: streak day (a timer auto-submit is not the learner's action).
 *  - a passed quiz pays through the QuizPassed event (see AwardQuizPassPoints).
 *
 * Runs after the write has committed, and never lets a failure undo or fail the learner's own work.
 */
final class LearningActivityObserver
{
    public bool $afterCommit = true;

    public function __construct(
        private readonly AwardPoints $points,
        private readonly RecordLearningActivity $streak,
    ) {}

    public function created(Model $model): void
    {
        $this->safely(function () use ($model): void {
            if ($model instanceof ItemCompletion) {
                $this->points->handle($model->enrolment_id, PointSource::ItemCompleted, $model->id, $model->completed_at);
                $this->day($model->enrolment_id, $model->completed_at);
            } elseif ($model instanceof AssignmentSubmission) {
                $this->day($model->enrolment_id, $model->submitted_at ?? now());
            }
        });
    }

    public function updated(Model $model): void
    {
        $this->safely(function () use ($model): void {
            if ($model instanceof AssignmentSubmission && $model->wasChanged('status') && $model->status === SubmissionStatus::Graded) {
                $this->points->handle($model->enrolment_id, PointSource::AssignmentGraded, $model->id, $model->graded_at ?? now());
            } elseif ($model instanceof QuizAttempt && $model->wasChanged('status') && $model->status === QuizAttemptStatus::Submitted && ! $model->auto_submitted) {
                $this->day($model->enrolment_id, $model->submitted_at ?? now());
            }
        });
    }

    private function day(string $enrolmentId, CarbonInterface $at): void
    {
        $userId = Enrolment::query()->whereKey($enrolmentId)->value('user_id');

        if (is_string($userId)) {
            $this->streak->handle($userId, $at);
        }
    }

    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
