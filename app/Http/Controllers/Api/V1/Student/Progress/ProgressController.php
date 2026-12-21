<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Progress;

use App\Actions\Student\Home\DeriveStudentState;
use App\Actions\Student\Home\ResolveOwnEnrolment;
use App\Actions\Student\Progress\BuildLeaderboard;
use App\Actions\Student\Progress\BuildProgress;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Student\Concerns\RespondsWithoutCohort;
use App\Http\Requests\Student\Classroom\ClassroomRequest;
use App\Http\Requests\Student\Progress\LeaderboardRequest;
use App\Http\Resources\Student\Progress\ProgressResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Progress and engagement for a cohort the learner belongs to (active or completed enrolment). A cohort that is not theirs
 * is the same 404 as one that does not exist; 409 NO_ACTIVE_COHORT when they have none.
 */
class ProgressController extends ApiController
{
    use RespondsWithoutCohort;

    /**
     * My progress in one cohort: live course completion, attendance, the average grade staff recorded, points, streak,
     * badges, and the certificate criteria (each with the rule from the admin settings, my figure, and whether it is met).
     * `?cohort_id=` picks a cohort (default: my most recent active one). Requires permission: student-achievements.view.
     */
    public function show(ClassroomRequest $request, ResolveOwnEnrolment $resolve, BuildProgress $progress, DeriveStudentState $state): ProgressResource|JsonResponse
    {
        $student = $this->student($request);
        $enrolment = $resolve->forRequest($student, $this->cohortId($request));

        if ($enrolment === null || $enrolment->cohort_id === null) {
            return $this->noActiveCohort($student, $state);
        }

        return new ProgressResource($progress->handle($enrolment));
    }

    /**
     * The cohort leaderboard: the top `top` learners (default 10, max 50) by points, and `me` with my own rank wherever
     * it falls. Opted-out learners show as "Anonymous learner" with no points. Ties go to whoever reached the total first.
     * Requires permission: student-achievements.view.
     */
    public function leaderboard(LeaderboardRequest $request, ResolveOwnEnrolment $resolve, BuildLeaderboard $board, DeriveStudentState $state): ProgressResource|JsonResponse
    {
        $student = $this->student($request);
        $enrolment = $resolve->forRequest($student, $this->cohortId($request));

        if ($enrolment === null || $enrolment->cohort_id === null) {
            return $this->noActiveCohort($student, $state);
        }

        return new ProgressResource($board->handle($enrolment, (int) $request->integer('top', BuildLeaderboard::DEFAULT_TOP)));
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }

    private function cohortId(Request $request): ?string
    {
        $cohortId = $request->input('cohort_id');

        return is_string($cohortId) ? $cohortId : null;
    }
}
