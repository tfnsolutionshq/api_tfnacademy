<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use App\Actions\Audit\RecordAuditLog;
use App\Actions\Student\Learn\UnlockRule;
use App\Enums\EnrolmentStatus;
use App\Enums\ItemType;
use App\Enums\QuizAttemptStatus;
use App\Exceptions\ItemLockedException;
use App\Exceptions\QuizException;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Starts an attempt, or resumes the one in progress (idempotent: asking twice never makes two).
 *
 * The server sets `started_at` and `expires_at` and shuffles the options of every question, then stores what the learner
 * is shown (with the correct answer) in the attempt's snapshot. Later edits to the questions cannot change this attempt.
 * Starts for one learner are serialised on their enrolment row, so attempt numbers and the attempt limit hold under
 * parallel requests (SQLite ignores the lock; checked once on MySQL).
 */
final class StartQuizAttempt
{
    public function __construct(
        private readonly UnlockRule $unlock,
        private readonly GradeQuizAttempt $grade,
        private readonly RecordAuditLog $audit,
    ) {}

    /**
     * @return array{attempt: QuizAttempt, created: bool}
     *
     * @throws ItemLockedException
     * @throws QuizException
     */
    public function handle(User $student, Enrolment $enrolment, ModuleItem $item, ?string $ip = null, ?string $userAgent = null): array
    {
        if ($item->type !== ItemType::Quiz) {
            throw new NotFoundHttpException;
        }

        if ($enrolment->status !== EnrolmentStatus::Active) {
            throw new AccessDeniedHttpException('This course is read-only because your enrolment is no longer active.');
        }

        $state = $this->unlock->state($item->module, $enrolment);

        if ($state['locked']) {
            throw new ItemLockedException($state['opens_at']);
        }

        $result = DB::transaction(function () use ($student, $enrolment, $item, $ip, $userAgent): array|QuizException {
            // The row exists, so this is a plain row lock (no gap lock): one start at a time per learner.
            Enrolment::query()->whereKey($enrolment->id)->lockForUpdate()->firstOrFail();

            $open = QuizAttempt::query()
                ->where('enrolment_id', $enrolment->id)
                ->where('module_item_id', $item->id)
                ->where('status', QuizAttemptStatus::InProgress->value)
                ->first();

            if ($open instanceof QuizAttempt) {
                if ($open->expires_at->isFuture()) {
                    return ['attempt' => $open, 'created' => false];
                }

                // Time ran out and the scheduled command has not closed it yet: close it here, with the same action.
                $locked = QuizAttempt::query()->whereKey($open->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === QuizAttemptStatus::InProgress) {
                    $this->grade->handle($locked, true);
                }
            }

            if (QuizAttempt::query()->where('enrolment_id', $enrolment->id)->where('module_item_id', $item->id)->where('passed', true)->exists()) {
                return QuizException::alreadyPassed();
            }

            $used = QuizAttempt::query()->where('enrolment_id', $enrolment->id)->where('module_item_id', $item->id)->count();

            if ($item->max_attempts !== null && $used >= $item->max_attempts) {
                return QuizException::noAttemptsLeft();
            }

            $questions = QuizQuestion::query()->where('module_item_id', $item->id)->orderBy('sort_order')->orderBy('id')->get();

            if ($questions->isEmpty() || $item->time_limit_minutes === null || $item->pass_percent === null) {
                throw new ConflictHttpException('This quiz is not ready yet.');
            }

            $now = now();
            $attempt = QuizAttempt::query()->create([
                'enrolment_id' => $enrolment->id,
                'module_item_id' => $item->id,
                'number' => $used === 0 ? 1 : ((int) QuizAttempt::query()->where('enrolment_id', $enrolment->id)->where('module_item_id', $item->id)->max('number')) + 1,
                'status' => QuizAttemptStatus::InProgress,
                'started_at' => $now,
                'expires_at' => $now->copy()->addMinutes($item->time_limit_minutes),
                'snapshot' => ['questions' => $questions->map(fn (QuizQuestion $question): array => $this->shuffled($question))->values()->all()],
                'question_count' => $questions->count(),
                'pass_percent' => $item->pass_percent,
            ]);

            $this->audit->handle($student, 'learn.quiz_started', $attempt, ['item_id' => $item->id, 'number' => $attempt->number], $ip, $userAgent);

            return ['attempt' => $attempt, 'created' => true];
        }, 3);

        // Refused only after the transaction has committed, so closing an expired attempt is kept, not rolled back.
        if ($result instanceof QuizException) {
            throw $result;
        }

        return $result;
    }

    /**
     * @return array{id: string, prompt: string, options: list<string>, correct_position: int, explanation: string|null}
     */
    private function shuffled(QuizQuestion $question): array
    {
        return QuizEngine::shuffled($question->id, $question->prompt, $question->options, $question->correct_index, $question->explanation);
    }
}
