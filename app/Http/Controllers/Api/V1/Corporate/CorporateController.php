<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Corporate;

use App\Actions\Corporate\CreateCorporateRequest;
use App\Actions\Corporate\GetCorporateContent;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Corporate\StoreCorporateRequest;
use App\Http\Resources\Corporate\CorporateContentResource;
use App\Http\Resources\Corporate\CorporateRequestResource;
use Illuminate\Http\JsonResponse;

class CorporateController extends ApiController
{
    /**
     * Retrieve corporate training areas, formats, customisation options, and process steps.
     *
     * Public endpoint (no permission required).
     */
    public function index(GetCorporateContent $action): JsonResponse
    {
        return $this->ok(new CorporateContentResource($action->handle()));
    }

    /**
     * Submit a corporate training proposal request.
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     */
    public function store(StoreCorporateRequest $request, CreateCorporateRequest $action): JsonResponse
    {
        $corporateRequest = $action->handle(
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        return $this->created(new CorporateRequestResource($corporateRequest));
    }
}
