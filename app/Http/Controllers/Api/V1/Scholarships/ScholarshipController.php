<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Scholarships;

use App\Actions\Scholarships\ListScholarships;
use App\Actions\Scholarships\ShowScholarship;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Scholarships\ListScholarshipsRequest;
use App\Http\Resources\Scholarships\ScholarshipResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ScholarshipController extends ApiController
{
    /**
     * List all active scholarships with tuition coverage and remaining balance.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListScholarshipsRequest $request, ListScholarships $action): AnonymousResourceCollection
    {
        return ScholarshipResource::collection(
            $action->handle($request->programmeSlug())
        );
    }

    /**
     * Retrieve a single active scholarship by code with computed tuition coverage.
     *
     * Public endpoint (no permission required).
     */
    public function show(string $code, ListScholarshipsRequest $request, ShowScholarship $action): ScholarshipResource
    {
        return new ScholarshipResource(
            $action->handle($code, $request->programmeSlug())
        );
    }
}
