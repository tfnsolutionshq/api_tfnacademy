<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Actions\Programmes\GenerateProgrammeSyllabusPdf;
use App\Actions\Programmes\ListFeaturedProgrammes;
use App\Actions\Programmes\ListProgrammes;
use App\Actions\Programmes\ShowProgramme;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Programmes\ListProgrammesRequest;
use App\Http\Resources\Programmes\ProgrammeCardResource;
use App\Http\Resources\Programmes\ProgrammeDetailResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProgrammeController extends ApiController
{
    /**
     * List published programmes with optional category filter and search.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListProgrammesRequest $request, ListProgrammes $action): AnonymousResourceCollection
    {
        $programmes = $action->handle(
            categorySlug: $request->categorySlug(),
            search: $request->searchQuery(),
            page: $request->page(),
            perPage: $request->perPage(),
        );

        return ProgrammeCardResource::collection($programmes);
    }

    /**
     * List published featured programmes.
     *
     * Public endpoint (no permission required).
     */
    public function featured(ListFeaturedProgrammes $action): AnonymousResourceCollection
    {
        return ProgrammeCardResource::collection($action->handle());
    }

    /**
     * Retrieve full detail for a published programme by slug.
     *
     * Public endpoint (no permission required).
     */
    public function show(string $slug, ShowProgramme $action): ProgrammeDetailResource
    {
        return new ProgrammeDetailResource($action->handle($slug));
    }

    /**
     * Download the generated PDF syllabus for a published programme.
     *
     * Public endpoint (no permission required).
     */
    public function syllabus(string $slug, GenerateProgrammeSyllabusPdf $action): Response
    {
        $pdf = $action->handle($slug);

        return response($pdf['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $pdf['filename']),
        ]);
    }
}
