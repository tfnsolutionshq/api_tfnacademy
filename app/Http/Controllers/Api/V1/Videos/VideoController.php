<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Videos;

use App\Actions\Videos\ListPublicVideos;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Videos\ListVideosRequest;
use App\Http\Resources\Videos\VideoResource;
use App\Models\Video;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VideoController extends ApiController
{
    /**
     * List published videos.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListVideosRequest $request, ListPublicVideos $action): AnonymousResourceCollection
    {
        $category = $request->validated('category');

        return VideoResource::collection($action->handle(
            category: is_string($category) ? $category : null,
            page: (int) ($request->validated('page') ?? 1),
            perPage: (int) ($request->validated('per_page') ?? 15),
        ));
    }

    /**
     * One published video.
     *
     * Public endpoint (no permission required).
     */
    public function show(string $video): VideoResource
    {
        return new VideoResource(Video::query()->published()->findOrFail($video));
    }
}
