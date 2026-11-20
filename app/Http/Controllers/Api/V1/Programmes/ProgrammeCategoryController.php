<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Actions\Programmes\ListProgrammeCategories;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Programmes\ProgrammeCategoryResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProgrammeCategoryController extends ApiController
{
    /**
     * List all programme categories ordered for display.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListProgrammeCategories $action): AnonymousResourceCollection
    {
        return ProgrammeCategoryResource::collection($action->handle());
    }
}
