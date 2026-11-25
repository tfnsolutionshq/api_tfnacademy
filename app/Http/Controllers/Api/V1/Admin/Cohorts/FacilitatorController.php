<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Cohorts;

use App\Actions\Admin\Cohorts\AssignFacilitator;
use App\Actions\Admin\Cohorts\EligibleFacilitators;
use App\Actions\Admin\Cohorts\ListCohorts;
use App\Actions\Admin\Cohorts\UnassignFacilitator;
use App\Enums\FacilitatorRole;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Cohorts\AssignFacilitatorRequest;
use App\Http\Resources\Admin\CohortResource;
use App\Http\Resources\Admin\FacilitatorResource;
use App\Models\Cohort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FacilitatorController extends AdminController
{
    /**
     * List accounts that can be assigned. Requires permission: cohorts.update.
     */
    public function index(Request $request, EligibleFacilitators $eligible): AnonymousResourceCollection
    {
        return $this->paginated($eligible->query(), $request, $eligible->definition(), FacilitatorResource::class);
    }

    /**
     * Assign a facilitator (or change their role). Requires permission: cohorts.update.
     */
    public function store(AssignFacilitatorRequest $request, Cohort $cohort, AssignFacilitator $assign): CohortResource
    {
        $assign->handle(
            $this->actor($request),
            $cohort,
            (string) $request->validated('user_id'),
            FacilitatorRole::from((string) $request->validated('role')),
        );

        return new CohortResource($cohort->load(ListCohorts::RELATIONS));
    }

    /**
     * Remove a facilitator. Requires permission: cohorts.update.
     */
    public function destroy(Request $request, Cohort $cohort, string $facilitator, UnassignFacilitator $unassign): JsonResponse
    {
        $unassign->handle($this->actor($request), $cohort, $facilitator);

        return $this->noContent();
    }
}
