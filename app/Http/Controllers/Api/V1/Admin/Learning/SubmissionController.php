<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Learning;

use App\Actions\Admin\Learning\GradeSubmission;
use App\Actions\Admin\Learning\ListSubmissions;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Learning\GradeSubmissionRequest;
use App\Http\Resources\Admin\Learning\SubmissionResource;
use App\Models\AssignmentSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubmissionController extends AdminController
{
    /**
     * Assignment submissions. Requires permission: assignments.view-any.
     */
    public function index(Request $request, ListSubmissions $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), SubmissionResource::class);
    }

    /**
     * Requires permission: assignments.view-any.
     */
    public function show(AssignmentSubmission $submission): SubmissionResource
    {
        return new SubmissionResource($submission->load(['item.module', 'enrolment.user', 'enrolment.cohort']));
    }

    /**
     * Grade (or correct the grade of) a submission. The learner is notified. Requires permission: assignments.grade.
     */
    public function grade(GradeSubmissionRequest $request, AssignmentSubmission $submission, GradeSubmission $grade): SubmissionResource
    {
        $graded = $grade->handle($this->actor($request), $submission, (int) $request->validated('score'), $request->validated('feedback'));

        return new SubmissionResource($graded->load(['item.module', 'enrolment.user', 'enrolment.cohort']));
    }
}
