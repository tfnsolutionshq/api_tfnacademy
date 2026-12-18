<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Applicant\Applications;

use App\Actions\Applications\LookupApplicationStatus;
use App\Actions\Applications\Tracker\ApplyDiscountCode;
use App\Actions\Applications\Tracker\ChooseCohort;
use App\Actions\Applications\Tracker\ListCohortChoices;
use App\Actions\Applications\Tracker\RenewSeatHold;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Applicant\Applications\ApplyCodeRequest;
use App\Http\Requests\Applicant\Applications\ChooseCohortRequest;
use App\Http\Requests\Applications\LookupApplicationStatusRequest;
use App\Http\Resources\Applicant\Applications\ApplicationTrackerResource;
use App\Models\Application;
use Illuminate\Http\JsonResponse;

/**
 * No account: every call proves ownership with the application's email or status token.
 */
class ApplicationController extends ApiController
{
    public function __construct(private readonly LookupApplicationStatus $lookup) {}

    /**
     * Application tracker. Public endpoint; needs the application's email or token.
     */
    public function show(string $reference, LookupApplicationStatusRequest $request): ApplicationTrackerResource
    {
        return new ApplicationTrackerResource($this->find($reference, $request));
    }

    /**
     * Cohorts that can be chosen. Public endpoint; needs the application's email or token.
     */
    public function cohorts(string $reference, LookupApplicationStatusRequest $request, ListCohortChoices $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->find($reference, $request))]);
    }

    public function chooseCohort(string $reference, ChooseCohortRequest $request, ChooseCohort $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->handle($application, (string) $request->validated('cohort_id'), null, $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    public function applyCode(string $reference, ApplyCodeRequest $request, ApplyDiscountCode $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->handle($application, (string) $request->validated('code'), null, $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    public function removeCode(string $reference, LookupApplicationStatusRequest $request, ApplyDiscountCode $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->remove($application, null, $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    public function renewHold(string $reference, LookupApplicationStatusRequest $request, RenewSeatHold $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->handle($application, null, $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    private function find(string $reference, LookupApplicationStatusRequest $request): Application
    {
        return $this->lookup->handle($reference, $request->applicantEmail(), $request->statusToken());
    }
}
