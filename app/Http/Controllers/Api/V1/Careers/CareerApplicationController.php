<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Careers;

use App\Actions\Careers\CreateCareerApplication;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Careers\StoreCareerApplicationRequest;
use App\Http\Resources\Careers\CareerApplicationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

class CareerApplicationController extends ApiController
{
    /**
     * Submit a career or volunteer application with optional CV upload.
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     */
    public function store(StoreCareerApplicationRequest $request, CreateCareerApplication $action): JsonResponse
    {
        $cv = $request->file('cv');
        $uploadedCv = $cv instanceof UploadedFile ? $cv : null;

        $application = $action->handle(
            data: $request->validated(),
            cv: $uploadedCv,
            ipAddress: $request->ip(),
        );

        return $this->created(new CareerApplicationResource($application));
    }
}
