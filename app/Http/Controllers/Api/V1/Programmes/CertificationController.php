<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Actions\Programmes\ListPublicCertifications;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Programmes\ListCertificationsRequest;
use App\Http\Resources\Programmes\CertificationListResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CertificationController extends ApiController
{
    /**
     * List certifications offered by published programmes, filterable by name, category and programme.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListCertificationsRequest $request, ListPublicCertifications $action): AnonymousResourceCollection
    {
        return CertificationListResource::collection($action->handle(
            search: $request->searchQuery(),
            categorySlug: $request->categorySlug(),
            programmeSlug: $request->programmeSlug(),
            page: $request->page(),
            perPage: $request->perPage(),
        ));
    }
}
