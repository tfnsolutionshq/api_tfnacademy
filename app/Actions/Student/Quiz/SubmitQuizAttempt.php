<?php

declare(strict_types=1);

namespace App\Actions\Student\Quiz;

use App\Enums\EnrolmentStatus;
use App\Enums\QuizAttemptStatus;
use App\Models\Enrolment;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Ends an attempt and grades it on the server.
 *
 * `handle` is the learner pressing submit: idempotent (a repeat returns the same graded attempt, nothing is graded or
 * audited twice) and allowed after `expires_at` too (it grades what was saved in time; late answers were refused).
 * `auto` is the scheduled command closing an attempt whose time ran out. Both take the attempt's row lock, so a submit
 * racing the command grades exactly once.
 */
final class SubmitQuizAttempt
{
    public function __construct(private readonly GradeQuizAttempt $grade) {}

    public function handle(User $student, Enrolment $enrolment, QuizAttempt $attempt, ?string $ip = null, ?string $userAgent = null): QuizAttempt
    {
        if ($enrolment->status !== EnrolmentStatus::Active) {
            throw new AccessDeniedHttpException('This course is read-only because your enrolment is no longer active.');
        }

        return DB::transaction(function () use ($student, $attempt, $ip, $userAgent): QuizAttempt {
            $locked = QuizAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === QuizAttemptStatus::Submitted) {
                return $locked;
            }

            return $this->grade->handle($locked, false, $student, $ip, $userAgent);
        }, 3);
    }

    /**
     * Closes one attempt whose time has run out. False when there was nothing to do (already graded, or not expired).
     */
    public function auto(string $attemptId): bool
    {
        return DB::transaction(function () use ($attemptId): bool {
            $locked = QuizAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();

            if (! $locked instanceof QuizAttempt || $locked->status !== QuizAttemptStatus::InProgress || $locked->expires_at->isFuture()) {
                return false;
            }

            $this->grade->handle($locked, true);

            return true;
        }, 3);
    }
}
