<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Blog;

use App\Actions\Blog\ListBlogCategories;
use App\Actions\Blog\ListBlogPosts;
use App\Actions\Blog\ShowBlogPost;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Blog\ListBlogPostsRequest;
use App\Http\Resources\Blog\BlogCategoryResource;
use App\Http\Resources\Blog\BlogPostCardResource;
use App\Http\Resources\Blog\BlogPostDetailResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BlogController extends ApiController
{
    /**
     * List published blog posts with optional category filter and search.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListBlogPostsRequest $request, ListBlogPosts $action): AnonymousResourceCollection
    {
        $posts = $action->handle(
            categorySlug: $request->categorySlug(),
            search: $request->searchQuery(),
            page: $request->page(),
            perPage: $request->perPage(),
        );

        return BlogPostCardResource::collection($posts);
    }

    /**
     * List blog categories ordered by sort_order with published article counts.
     *
     * Public endpoint (no permission required).
     */
    public function categories(ListBlogCategories $action): AnonymousResourceCollection
    {
        return BlogCategoryResource::collection($action->handle());
    }

    /**
     * Retrieve a single published blog post by slug alongside up to 3 related posts.
     *
     * Public endpoint (no permission required).
     */
    public function show(string $slug, ShowBlogPost $action): BlogPostDetailResource
    {
        return new BlogPostDetailResource($action->handle($slug));
    }
}
