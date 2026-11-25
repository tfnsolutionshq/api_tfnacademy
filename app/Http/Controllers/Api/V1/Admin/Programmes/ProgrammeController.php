<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Programmes;

use App\Actions\Admin\Programmes\ChangeProgrammeStatus;
use App\Actions\Admin\Programmes\CreateProgramme;
use App\Actions\Admin\Programmes\DeleteProgramme;
use App\Actions\Admin\Programmes\ListCategories;
use App\Actions\Admin\Programmes\ListCertifications;
use App\Actions\Admin\Programmes\ListProgrammes;
use App\Actions\Admin\Programmes\ListProgrammeVersions;
use App\Actions\Admin\Programmes\PublishProgrammeVersion;
use App\Actions\Admin\Programmes\UpdateProgramme;
use App\Enums\ProgrammeStatus;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Programmes\ChangeStatusRequest;
use App\Http\Requests\Admin\Programmes\ProgrammeRules;
use App\Http\Requests\Admin\Programmes\StoreProgrammeRequest;
use App\Http\Requests\Admin\Programmes\UpdateProgrammeRequest;
use App\Http\Resources\Admin\CategoryResource;
use App\Http\Resources\Admin\CertificationResource;
use App\Http\Resources\Admin\ProgrammeResource;
use App\Http\Resources\Admin\ProgrammeVersionResource;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProgrammeController extends AdminController
{
    public const DETAIL_RELATIONS = ['category', 'certifications', 'levels.modules', 'levels.projects'];

    /**
     * List programmes of every status. Requires permission: programmes.view-any.
     */
    public function index(Request $request, ListProgrammes $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), ProgrammeResource::class);
    }

    /**
     * Show a programme with its curriculum. Requires permission: programmes.view.
     */
    public function show(Programme $programme): ProgrammeResource
    {
        return $this->detail($programme);
    }

    /**
     * Create a draft programme. Requires permission: programmes.create.
     */
    public function store(StoreProgrammeRequest $request, CreateProgramme $create): JsonResponse
    {
        $programme = $create->handle($this->actor($request), ProgrammeRules::normalise($request->validated()));

        return $this->created($this->detail($programme));
    }

    /**
     * Update programme details. Requires permission: programmes.update.
     */
    public function update(UpdateProgrammeRequest $request, Programme $programme, UpdateProgramme $update): ProgrammeResource
    {
        return $this->detail($update->handle($this->actor($request), $programme, ProgrammeRules::normalise($request->validated())));
    }

    /**
     * Move a programme between draft, in review, published and archived. Requires permission: programmes.publish.
     */
    public function status(ChangeStatusRequest $request, Programme $programme, ChangeProgrammeStatus $change): ProgrammeResource
    {
        $status = ProgrammeStatus::from((string) $request->validated('status'));

        return $this->detail($change->handle($this->actor($request), $programme, $status));
    }

    /**
     * Publish the current content as a new version. Requires permission: programmes.publish.
     */
    public function publishVersion(Request $request, Programme $programme, PublishProgrammeVersion $publish): ProgrammeResource
    {
        return $this->detail($publish->handle($this->actor($request), $programme));
    }

    /**
     * Delete an unused programme. Requires permission: programmes.delete.
     */
    public function destroy(Request $request, Programme $programme, DeleteProgramme $delete): JsonResponse
    {
        $delete->handle($this->actor($request), $programme);

        return $this->noContent();
    }

    /**
     * List a programme's published versions. Requires permission: programmes.view.
     */
    public function versions(Request $request, Programme $programme, ListProgrammeVersions $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query($programme), $request, $list->definition(), ProgrammeVersionResource::class);
    }

    /**
     * Show one published version. Requires permission: programmes.view.
     */
    public function version(Programme $programme, ProgrammeVersion $version): ProgrammeVersionResource
    {
        return new ProgrammeVersionResource($version);
    }

    /**
     * List programme categories. Requires permission: programmes.view-any.
     */
    public function categories(Request $request, ListCategories $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), CategoryResource::class);
    }

    /**
     * List known certifications. Requires permission: programmes.view-any.
     */
    public function certifications(Request $request, ListCertifications $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), CertificationResource::class);
    }

    private function detail(Programme $programme): ProgrammeResource
    {
        return new ProgrammeResource($programme->load(self::DETAIL_RELATIONS)->loadCount('cohorts'));
    }
}
