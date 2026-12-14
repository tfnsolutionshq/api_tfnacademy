<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Videos;

use App\Actions\Videos\ListPublicVideoCategories;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Videos\VideoCategoryResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VideoCategoryController extends ApiController
{
    /**
     * List video categories that have published videos.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListPublicVideoCategories $action): AnonymousResourceCollection
    {
        return VideoCategoryResource::collection($action->handle());
    }
}
