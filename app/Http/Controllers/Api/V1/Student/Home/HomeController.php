<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Home;

use App\Actions\Student\Home\BuildStudentDashboard;
use App\Actions\Student\Home\DeriveStudentState;
use App\Actions\Student\Home\ResolveOwnEnrolment;
use App\Enums\ApiErrorCode;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Home\DashboardRequest;
use App\Http\Resources\Student\Home\DashboardResource;
use App\Http\Resources\Student\Home\StateResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends ApiController
{
    /**
     * The one state the front end switches on (`password_change_required`, `active`, `awaiting_allocation`,
     * `awaiting_payment`, `completed`, `none`), my enrolments, and a `waiting` block while payment or allocation is
     * pending. Also answers while a password change is still required. Requires permission: student-dashboard.view.
     */
    public function state(Request $request, DeriveStudentState $state): StateResource
    {
        /** @var User $student */
        $student = $request->user();

        return new StateResource($state->handle($student));
    }

    /**
     * Home screen of one cohort (`?cohort_id=`, default: my most recent active cohort). 404 for a cohort I am not in
     * with an active or completed enrolment; 409 NO_ACTIVE_COHORT when I have none. Requires permission:
     * student-dashboard.view.
     */
    public function dashboard(DashboardRequest $request, ResolveOwnEnrolment $resolve, BuildStudentDashboard $dashboard, DeriveStudentState $state): DashboardResource|JsonResponse
    {
        /** @var User $student */
        $student = $request->user();
        $cohortId = $request->validated('cohort_id');

        $enrolment = is_string($cohortId) ? $resolve->forCohort($student, $cohortId) : $resolve->default($student);

        if ($enrolment === null) {
            return response()->json([
                'message' => 'You are not in a cohort yet.',
                'errors' => (object) [],
                'code' => ApiErrorCode::NoActiveCohort->value,
                'state' => $state->handle($student)['state']->value,
            ], 409);
        }

        return new DashboardResource($dashboard->handle($enrolment));
    }
}
