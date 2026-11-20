<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Testimonials;

use App\Actions\Testimonials\ListPublicTestimonials;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Testimonials\TestimonialResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TestimonialController extends ApiController
{
    /**
     * List published student testimonials ordered by sort_order.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListPublicTestimonials $action): AnonymousResourceCollection
    {
        return TestimonialResource::collection($action->handle());
    }
}
