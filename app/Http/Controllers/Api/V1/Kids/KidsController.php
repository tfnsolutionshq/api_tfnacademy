<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Kids;

use App\Actions\Kids\CreateKidsRegistration;
use App\Actions\Kids\GetKidsContent;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Kids\StoreKidsRegistrationRequest;
use App\Http\Resources\Kids\KidsContentResource;
use App\Http\Resources\Kids\KidsRegistrationResource;
use Illuminate\Http\JsonResponse;

class KidsController extends ApiController
{
    /**
     * Retrieve Kids & Teens programmes and age groups.
     *
     * Public endpoint (no permission required).
     */
    public function index(GetKidsContent $action): JsonResponse
    {
        return $this->ok(new KidsContentResource($action->handle()));
    }

    /**
     * Submit a parent/guardian registration of interest for Kids & Teens.
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     */
    public function store(StoreKidsRegistrationRequest $request, CreateKidsRegistration $action): JsonResponse
    {
        $registration = $action->handle(
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        return $this->created(new KidsRegistrationResource($registration));
    }
}
