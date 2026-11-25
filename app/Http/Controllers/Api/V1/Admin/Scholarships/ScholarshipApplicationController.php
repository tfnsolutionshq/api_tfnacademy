<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Scholarships;

use App\Actions\Admin\Scholarships\AwardScholarship;
use App\Actions\Admin\Scholarships\DeclineScholarship;
use App\Actions\Admin\Scholarships\RecordTestScore;
use App\Actions\Admin\Scholarships\SendAptitudeTest;
use App\Enums\ApplicationType;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Scholarships\AwardScholarshipRequest;
use App\Http\Requests\Admin\Scholarships\DeclineScholarshipRequest;
use App\Http\Requests\Admin\Scholarships\RecordTestScoreRequest;
use App\Http\Resources\Admin\Scholarships\ScholarshipApplicationResource;
use App\Models\Application;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ScholarshipApplicationController extends AdminController
{
    private function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'email', 'reference'],
            filters: [
                'status' => Filter::exact('status'),
                'scholarship_id' => Filter::exact('scholarship_id'),
                'programme_id' => Filter::exact('programme_id'),
            ],
            sorts: [
                'created_at' => 'created_at',
                'submitted_at' => 'submitted_at',
                'name' => 'name',
            ],
            defaultSort: '-created_at',
        );
    }

    /**
     * List scholarship applications. Requires permission: scholarship-applications.view-any.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Application::query()
            ->with(['programme', 'cohort', 'scholarship', 'scholarshipDetail'])
            ->where('type', ApplicationType::Scholarship->value)
            ->whereNotNull('submitted_at');

        return $this->paginated($query, $request, $this->definition(), ScholarshipApplicationResource::class);
    }

    /**
     * Show a single scholarship application. Requires permission: scholarship-applications.view.
     */
    public function show(Application $application): ScholarshipApplicationResource
    {
        $application->loadMissing(['programme', 'cohort', 'scholarship', 'scholarshipDetail']);

        return new ScholarshipApplicationResource($application);
    }

    /**
     * Send the aptitude test invite. Requires permission: scholarship-applications.review.
     */
    public function sendTest(Request $request, Application $application, SendAptitudeTest $action): JsonResponse
    {
        $result = $action->handle($this->actor($request), $application);

        return $this->ok(new ScholarshipApplicationResource($result->load(['programme', 'scholarship', 'scholarshipDetail'])));
    }

    /**
     * Record the aptitude test score. Requires permission: scholarship-applications.review.
     */
    public function score(RecordTestScoreRequest $request, Application $application, RecordTestScore $action): JsonResponse
    {
        $result = $action->handle($this->actor($request), $application, $request->score());

        return $this->ok(new ScholarshipApplicationResource($result->load(['programme', 'scholarship', 'scholarshipDetail'])));
    }

    /**
     * Award the scholarship (100% or partial). Requires permission: scholarship-applications.decide.
     */
    public function award(AwardScholarshipRequest $request, Application $application, AwardScholarship $action): JsonResponse
    {
        $result = $action->handle($this->actor($request), $application, $request->note());

        return $this->ok(new ScholarshipApplicationResource($result->load(['programme', 'cohort', 'scholarship', 'scholarshipDetail'])));
    }

    /**
     * Decline the scholarship application. Requires permission: scholarship-applications.decide.
     */
    public function decline(DeclineScholarshipRequest $request, Application $application, DeclineScholarship $action): JsonResponse
    {
        $result = $action->handle($this->actor($request), $application, $request->note());

        return $this->ok(new ScholarshipApplicationResource($result->load(['programme', 'scholarship', 'scholarshipDetail'])));
    }
}
