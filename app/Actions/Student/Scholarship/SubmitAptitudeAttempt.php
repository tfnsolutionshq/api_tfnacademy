<?php

declare(strict_types=1);

namespace App\Actions\Student\Scholarship;

use App\Enums\QuizAttemptStatus;
use App\Models\Application;
use App\Models\AptitudeAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ends an attempt and grades it on the server.
 *
 * `handle` is the applicant pressing submit: idempotent (a repeat returns the same graded attempt, nothing is graded or
 * audited twice) and allowed after `expires_at` too (it grades what was saved in time; late answers were refused).
 * `auto` is the scheduled command closing an attempt whose time ran out. Both lock the application row and then the
 * attempt row, so a submit racing the command, or a start, grades exactly once and never deadlocks.
 */
final class SubmitAptitudeAttempt
{
    public function __construct(private readonly GradeAptitudeAttempt $grade) {}

    public function handle(Application $application, AptitudeAttempt $attempt, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): AptitudeAttempt
    {
        return DB::transaction(function () use ($application, $attempt, $actor, $ip, $userAgent): AptitudeAttempt {
            $lockedApplication = Application::query()->whereKey($application->id)->lockForUpdate()->with('scholarshipDetail')->firstOrFail();
            $locked = AptitudeAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === QuizAttemptStatus::Submitted) {
                return $locked;
            }

            return $this->grade->handle($lockedApplication, $locked, false, $actor, $ip, $userAgent);
        }, 3);
    }

    /**
     * Closes one attempt whose time has run out. False when there was nothing to do (already graded, or not expired).
     */
    public function auto(string $attemptId): bool
    {
        $applicationId = AptitudeAttempt::query()->whereKey($attemptId)->value('application_id');

        if (! is_string($applicationId)) {
            return false;
        }

        return DB::transaction(function () use ($applicationId, $attemptId): bool {
            $application = Application::query()->whereKey($applicationId)->lockForUpdate()->with('scholarshipDetail')->first();
            $locked = AptitudeAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();

            if (! $application instanceof Application || ! $locked instanceof AptitudeAttempt
                || $locked->status !== QuizAttemptStatus::InProgress || $locked->expires_at->isFuture()) {
                return false;
            }

            $this->grade->handle($application, $locked, true);

            return true;
        }, 3);
    }
}
