<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Content;

use App\Actions\Admin\Content\ListBlogCategories;
use App\Actions\Admin\Content\SaveBlogCategory;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Content\BlogCategoryRequest;
use App\Http\Resources\Admin\Content\BlogCategoryResource;
use App\Models\BlogCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BlogCategoryController extends AdminController
{
    /**
     * Requires permission: blog.view-any.
     */
    public function index(Request $request, ListBlogCategories $categories): AnonymousResourceCollection
    {
        return $this->paginated($categories->query(), $request, $categories->definition(), BlogCategoryResource::class);
    }

    /**
     * Requires permission: blog-categories.manage.
     */
    public function store(BlogCategoryRequest $request, SaveBlogCategory $action): JsonResponse
    {
        return $this->created(new BlogCategoryResource($action->save($this->actor($request), $request->validated())));
    }

    /**
     * Requires permission: blog-categories.manage.
     */
    public function update(BlogCategoryRequest $request, BlogCategory $blogCategory, SaveBlogCategory $action): BlogCategoryResource
    {
        return new BlogCategoryResource($action->save($this->actor($request), $request->validated(), $blogCategory));
    }

    /**
     * Delete an empty category. Requires permission: blog-categories.manage.
     */
    public function destroy(Request $request, BlogCategory $blogCategory, SaveBlogCategory $action): JsonResponse
    {
        $action->delete($this->actor($request), $blogCategory);

        return $this->noContent();
    }
}
