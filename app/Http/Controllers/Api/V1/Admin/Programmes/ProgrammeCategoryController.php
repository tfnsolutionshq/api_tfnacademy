<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Programmes;

use App\Actions\Admin\Programmes\SaveProgrammeCategory;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Programmes\ProgrammeCategoryRequest;
use App\Http\Resources\Admin\CategoryResource;
use App\Models\ProgrammeCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgrammeCategoryController extends AdminController
{
    /**
     * Requires permission: programme-categories.manage.
     */
    public function store(ProgrammeCategoryRequest $request, SaveProgrammeCategory $action): JsonResponse
    {
        return $this->created(new CategoryResource($action->save($this->actor($request), $request->validated())));
    }

    /**
     * Requires permission: programme-categories.manage.
     */
    public function update(ProgrammeCategoryRequest $request, ProgrammeCategory $programmeCategory, SaveProgrammeCategory $action): CategoryResource
    {
        return new CategoryResource($action->save($this->actor($request), $request->validated(), $programmeCategory));
    }

    /**
     * Delete a category no programme uses. Requires permission: programme-categories.manage.
     */
    public function destroy(Request $request, ProgrammeCategory $programmeCategory, SaveProgrammeCategory $action): JsonResponse
    {
        $action->delete($this->actor($request), $programmeCategory);

        return $this->noContent();
    }
}
