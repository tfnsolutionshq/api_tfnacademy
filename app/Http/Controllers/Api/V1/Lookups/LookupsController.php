<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Lookups;

use App\Actions\Lookups\GetLookups;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Lookups\LookupsResource;

class LookupsController extends ApiController
{
    /**
     * Retrieve controlled lookup option lists for public forms.
     *
     * Public endpoint (no permission required).
     */
    public function __invoke(GetLookups $action): LookupsResource
    {
        return new LookupsResource($action->handle());
    }
}
