<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Careers;

use App\Actions\Careers\ListOpenCareerRoles;
use App\Actions\Careers\ShowOpenCareerRole;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Careers\ListCareerRolesRequest;
use App\Http\Resources\Careers\CareerRoleResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CareerRoleController extends ApiController
{
    /**
     * List open career roles, optionally filtered by department.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListCareerRolesRequest $request, ListOpenCareerRoles $action): AnonymousResourceCollection
    {
        return CareerRoleResource::collection(
            $action->handle($request->department())
        );
    }

    /**
     * Retrieve a single open career role by code.
     *
     * Public endpoint (no permission required).
     */
    public function show(string $code, ShowOpenCareerRole $action): CareerRoleResource
    {
        return new CareerRoleResource($action->handle($code));
    }
}
