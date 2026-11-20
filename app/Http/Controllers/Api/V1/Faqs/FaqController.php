<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Faqs;

use App\Actions\Faqs\ListPublicFaqs;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Faqs\FaqResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FaqController extends ApiController
{
    /**
     * List published frequently asked questions.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListPublicFaqs $action): AnonymousResourceCollection
    {
        return FaqResource::collection($action->handle());
    }
}
