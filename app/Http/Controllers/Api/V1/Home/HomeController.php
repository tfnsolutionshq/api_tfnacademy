<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Home;

use App\Actions\Home\GetHomeAggregate;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Home\HomeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends ApiController
{
    /**
     * Retrieve the cached homepage aggregate payload (featured programmes, latest 3 blog posts,
     * testimonials, TFN Hub teaser, and summary counts).
     *
     * Public endpoint (no permission required).
     */
    public function __invoke(Request $request, GetHomeAggregate $action): JsonResponse
    {
        return $this->ok(new HomeResource($action->handle($request)));
    }
}
