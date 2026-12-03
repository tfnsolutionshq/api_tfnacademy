<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Cohorts;

use App\Actions\Admin\Cohorts\CreateCohort;
use App\Actions\Admin\Cohorts\DeleteCohort;
use App\Actions\Admin\Cohorts\ListCohorts;
use App\Actions\Admin\Cohorts\TransitionCohort;
use App\Actions\Admin\Cohorts\UpdateCohort;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Cohorts\StoreCohortRequest;
use App\Http\Requests\Admin\Cohorts\UpdateCohortRequest;
use App\Http\Resources\Admin\CohortResource;
use App\Models\Cohort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CohortController extends AdminController
{
    /**
     * List cohorts. Requires permission: cohorts.view-any.
     */
    public function index(Request $request, ListCohorts $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), CohortResource::class);
    }

    /**
     * Show a cohort. Requires permission: cohorts.view.
     */
    public function show(Cohort $cohort): CohortResource
    {
        return $this->detail($cohort);
    }

    /**
     * Create a draft cohort, optionally with a lead facilitator. Requires permission: cohorts.create
     * (plus cohorts.update to set `lead_facilitator_id`).
     */
    public function store(StoreCohortRequest $request, CreateCohort $create): JsonResponse
    {
        return $this->created($this->detail($create->handle($this->actor($request), $request->attributesForCohort(), $request->leadFacilitatorId())));
    }

    /**
     * Update a cohort. Requires permission: cohorts.update (plus cohorts.manage-seats to change capacity).
     */
    public function update(UpdateCohortRequest $request, Cohort $cohort, UpdateCohort $update): CohortResource
    {
        return $this->detail($update->handle($this->actor($request), $cohort, $request->attributesForCohort()));
    }

    /**
     * Delete an unused cohort. Requires permission: cohorts.delete.
     */
    public function destroy(Request $request, Cohort $cohort, DeleteCohort $delete): JsonResponse
    {
        $delete->handle($this->actor($request), $cohort);

        return $this->noContent();
    }

    /**
     * Open enrolment. Requires permission: cohorts.update.
     */
    public function open(Request $request, Cohort $cohort, TransitionCohort $transition): CohortResource
    {
        return $this->detail($transition->open($this->actor($request), $cohort));
    }

    /**
     * Close enrolment (back to draft). Requires permission: cohorts.update.
     */
    public function close(Request $request, Cohort $cohort, TransitionCohort $transition): CohortResource
    {
        return $this->detail($transition->close($this->actor($request), $cohort));
    }

    /**
     * Start the cohort and pin its programme version. Requires permission: cohorts.update.
     */
    public function start(Request $request, Cohort $cohort, TransitionCohort $transition): CohortResource
    {
        return $this->detail($transition->start($this->actor($request), $cohort));
    }

    /**
     * Mark a running cohort completed. Requires permission: cohorts.update.
     */
    public function complete(Request $request, Cohort $cohort, TransitionCohort $transition): CohortResource
    {
        return $this->detail($transition->complete($this->actor($request), $cohort));
    }

    private function detail(Cohort $cohort): CohortResource
    {
        return (new CohortResource($cohort->refresh()->load(ListCohorts::RELATIONS)))->withPendingApplications();
    }
}
