<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Cohorts;

use App\Actions\Admin\Cohorts\ListCohortMembers;
use App\Actions\Admin\Cohorts\MoveEnrolment;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Cohorts\MoveMemberRequest;
use App\Http\Resources\Admin\CohortMemberResource;
use App\Models\Cohort;
use App\Models\Enrolment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MemberController extends AdminController
{
    /**
     * List a cohort's learners. Requires permission: enrolments.view-any.
     */
    public function index(Request $request, Cohort $cohort, ListCohortMembers $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query($cohort), $request, $list->definition(), CohortMemberResource::class);
    }

    /**
     * Move a learner to another open cohort of the same programme. Requires permission: cohorts.manage-seats.
     */
    public function move(MoveMemberRequest $request, Cohort $cohort, Enrolment $enrolment, MoveEnrolment $move): CohortMemberResource
    {
        $moved = $move->handle($this->actor($request), $cohort, $enrolment, (string) $request->validated('target_cohort_id'));

        return new CohortMemberResource($moved->load('application'));
    }
}
