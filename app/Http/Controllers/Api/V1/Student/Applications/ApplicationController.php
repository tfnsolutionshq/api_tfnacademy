<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Applications;

use App\Actions\Applications\Tracker\ApplyDiscountCode;
use App\Actions\Applications\Tracker\ChooseCohort;
use App\Actions\Applications\Tracker\ListCohortChoices;
use App\Actions\Applications\Tracker\RenewSeatHold;
use App\Actions\Student\Shared\ListOwnApplications;
use App\Actions\Student\Shared\OwnRecords;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Applications\ApplyCodeRequest;
use App\Http\Requests\Student\Applications\ChooseCohortRequest;
use App\Http\Resources\Student\Applications\ApplicationTrackerResource;
use App\Models\Application;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ApplicationController extends ApiController
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * My applications. Requires permission: student-payments.view.
     */
    public function index(Request $request, ListOwnApplications $list): AnonymousResourceCollection
    {
        return ApplicationTrackerResource::collection(
            ListQuery::paginate($list->query($this->student($request)), $request, $list->definition()),
        );
    }

    /**
     * Tracker for one of my applications. Requires permission: student-payments.view.
     */
    public function show(string $reference, Request $request): ApplicationTrackerResource
    {
        return new ApplicationTrackerResource($this->find($reference, $request));
    }

    /**
     * Cohorts I can choose. Requires permission: student-cohorts.choose.
     */
    public function cohorts(string $reference, Request $request, ListCohortChoices $action): JsonResponse
    {
        return response()->json(['data' => $action->handle($this->find($reference, $request))]);
    }

    /**
     * Requires permission: student-cohorts.choose.
     */
    public function chooseCohort(string $reference, ChooseCohortRequest $request, ChooseCohort $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->handle($application, (string) $request->validated('cohort_id'), $this->student($request), $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    /**
     * Requires permission: student-payments.create.
     */
    public function applyCode(string $reference, ApplyCodeRequest $request, ApplyDiscountCode $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->handle($application, (string) $request->validated('code'), $this->student($request), $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    /**
     * Requires permission: student-payments.create.
     */
    public function removeCode(string $reference, Request $request, ApplyDiscountCode $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->remove($application, $this->student($request), $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    /**
     * Requires permission: student-payments.create.
     */
    public function renewHold(string $reference, Request $request, RenewSeatHold $action): ApplicationTrackerResource
    {
        $application = $this->find($reference, $request);
        $action->handle($application, $this->student($request), $request->ip(), $request->userAgent());

        return new ApplicationTrackerResource($application->fresh());
    }

    /** Someone else's application looks exactly like a missing one. */
    private function find(string $reference, Request $request): Application
    {
        return $this->own->applications($this->student($request))->where('reference', strtoupper(trim($reference)))->firstOrFail();
    }

    private function student(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
