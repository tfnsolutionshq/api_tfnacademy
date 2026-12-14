<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Content;

use App\Actions\Admin\Content\ListVideoCategories;
use App\Actions\Admin\Content\SaveVideoCategory;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Content\VideoCategoryRequest;
use App\Http\Resources\Admin\Content\VideoCategoryResource;
use App\Models\VideoCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VideoCategoryController extends AdminController
{
    /**
     * Requires permission: videos.view-any.
     */
    public function index(Request $request, ListVideoCategories $categories): AnonymousResourceCollection
    {
        return $this->paginated($categories->query(), $request, $categories->definition(), VideoCategoryResource::class);
    }

    /**
     * Requires permission: video-categories.manage.
     */
    public function store(VideoCategoryRequest $request, SaveVideoCategory $action): JsonResponse
    {
        return $this->created(new VideoCategoryResource($action->save($this->actor($request), $request->validated())));
    }

    /**
     * Requires permission: video-categories.manage.
     */
    public function update(VideoCategoryRequest $request, VideoCategory $videoCategory, SaveVideoCategory $action): VideoCategoryResource
    {
        return new VideoCategoryResource($action->save($this->actor($request), $request->validated(), $videoCategory));
    }

    /**
     * Delete an empty category. Requires permission: video-categories.manage.
     */
    public function destroy(Request $request, VideoCategory $videoCategory, SaveVideoCategory $action): JsonResponse
    {
        $action->delete($this->actor($request), $videoCategory);

        return $this->noContent();
    }
}
