<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Learn;

use App\Actions\Student\Home\DeriveStudentState;
use App\Actions\Student\Home\ResolveOwnEnrolment;
use App\Actions\Student\Learn\BuildItemDetail;
use App\Actions\Student\Learn\BuildModuleList;
use App\Actions\Student\Learn\CalculateCompletion;
use App\Actions\Student\Learn\MarkItemComplete;
use App\Actions\Student\Learn\ResolveLearningItem;
use App\Actions\Student\Learn\SubmissionPresenter;
use App\Actions\Student\Learn\SubmitAssignment;
use App\Enums\ItemType;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Student\Concerns\RespondsWithoutCohort;
use App\Http\Requests\Student\Learn\LearnRequest;
use App\Http\Requests\Student\Learn\SubmitAssignmentRequest;
use App\Http\Resources\Student\Learn\LearnResource;
use App\Models\AssignmentSubmission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LearnController extends ApiController
{
    use RespondsWithoutCohort;

    /**
     * My course outline: published modules (grouped by level) with their items, what is done and what is locked, and
     * overall completion. `?cohort_id=` picks a cohort; default is my most recent active one. 404 for a cohort I may
     * not read; 409 NO_ACTIVE_COHORT when I have none. Requires permission: student-courses.view.
     */
    public function modules(LearnRequest $request, ResolveOwnEnrolment $resolve, BuildModuleList $modules, DeriveStudentState $state): LearnResource|JsonResponse
    {
        $student = $this->student($request);
        $enrolment = $resolve->forRequest($student, $this->cohortId($request));

        if ($enrolment === null) {
            return $this->noActiveCohort($student, $state);
        }

        return new LearnResource($modules->handle($enrolment));
    }

    /**
     * One item. Video and document come with a signed link (an external video link is passed through). 404 when it is
     * unpublished, in another programme or cohort, or not mine; 409 ITEM_LOCKED while its module is closed.
     * Requires permission: student-courses.view.
     */
    public function show(string $item, LearnRequest $request, ResolveLearningItem $resolve, BuildItemDetail $detail): LearnResource
    {
        $student = $this->student($request);
        $found = $resolve->handle($student, $item, $this->cohortId($request));

        return new LearnResource($detail->handle($student, $found['enrolment'], $found['item']));
    }

    /**
     * Mark a video or document done. Idempotent: 201 the first time, 200 after. Assignments and quizzes complete
     * through their own flows (409). Needs an active enrolment. Requires permission: student-courses.complete.
     */
    public function complete(string $item, LearnRequest $request, ResolveLearningItem $resolve, MarkItemComplete $mark, CalculateCompletion $completion): JsonResponse
    {
        $student = $this->student($request);
        $found = $resolve->handle($student, $item, $this->cohortId($request));
        $result = $mark->handle($student, $found['enrolment'], $found['item'], $request->ip(), $request->userAgent());

        return response()->json([
            'data' => [
                'item_id' => $found['item']->id,
                'completed' => true,
                'completed_at' => $result['completion']->completed_at->toIso8601String(),
                'completion' => $completion->handle($found['enrolment']),
            ],
        ], $result['created'] ? 201 : 200);
    }

    /**
     * My submission for an assignment, or `data: null` before I have one. Score and feedback show only once graded.
     * Requires permission: student-assignments.view.
     */
    public function submission(string $item, LearnRequest $request, ResolveLearningItem $resolve, SubmissionPresenter $presenter): JsonResponse
    {
        $found = $resolve->handle($this->student($request), $item, $this->cohortId($request));

        if ($found['item']->type !== ItemType::Assignment) {
            throw new NotFoundHttpException;
        }

        $submission = AssignmentSubmission::query()
            ->where('enrolment_id', $found['enrolment']->id)
            ->where('module_item_id', $found['item']->id)
            ->first();

        return response()->json([
            'data' => $submission === null ? null : $presenter->handle($submission, $found['item'], $found['enrolment']),
        ]);
    }

    /**
     * Submit notes and/or an http(s) link. Idempotent; editing is allowed until it is graded (then 409). Late work is
     * accepted and flagged. 201 the first time, 200 after. Needs an active enrolment. Requires permission:
     * student-assignments.submit.
     */
    public function submit(string $item, SubmitAssignmentRequest $request, ResolveLearningItem $resolve, SubmitAssignment $submit, SubmissionPresenter $presenter): JsonResponse
    {
        $student = $this->student($request);
        $found = $resolve->handle($student, $item, $this->cohortId($request));

        $result = $submit->handle(
            $student,
            $found['enrolment'],
            $found['item'],
            $request->validated('notes'),
            $request->validated('link'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => $presenter->handle($result['submission'], $found['item'], $found['enrolment']),
        ], $result['created'] ? 201 : 200);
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
