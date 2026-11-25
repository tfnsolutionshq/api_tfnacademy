<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Programmes;

use App\Actions\Admin\Programmes\PreviewProgramme;
use App\Actions\Admin\Programmes\ReorderModules;
use App\Actions\Admin\Programmes\SyncCertifications;
use App\Actions\Admin\Programmes\SyncCurriculum;
use App\Actions\Admin\Programmes\UpdateProgramme;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Programmes\CertificationsRequest;
use App\Http\Requests\Admin\Programmes\CurriculumRequest;
use App\Http\Requests\Admin\Programmes\PreviewProgrammeRequest;
use App\Http\Requests\Admin\Programmes\ProgrammeRules;
use App\Http\Requests\Admin\Programmes\ReorderModulesRequest;
use App\Http\Requests\Admin\Programmes\TagsRequest;
use App\Http\Requests\Admin\Programmes\ToolsRequest;
use App\Http\Requests\Admin\Programmes\WebsiteSettingsRequest;
use App\Http\Resources\Admin\ProgrammeResource;
use App\Http\Resources\Programmes\PublicProgrammeResource;
use App\Models\Programme;
use App\Models\ProgrammeLevel;

class ProgrammeContentController extends AdminController
{
    /**
     * Replace levels, modules and projects. Requires permission: programmes.update.
     */
    public function curriculum(CurriculumRequest $request, Programme $programme, SyncCurriculum $sync): ProgrammeResource
    {
        /** @var list<array<string, mixed>> $levels */
        $levels = $request->validated('levels');

        return $this->detail($sync->handle($this->actor($request), $programme, $levels));
    }

    /**
     * Reorder the modules of one level. Requires permission: programmes.update.
     */
    public function reorderModules(
        ReorderModulesRequest $request,
        Programme $programme,
        ProgrammeLevel $level,
        ReorderModules $reorder,
    ): ProgrammeResource {
        /** @var list<string> $ids */
        $ids = $request->validated('module_ids');

        $reorder->handle($this->actor($request), $programme, $level, $ids);

        return $this->detail($programme);
    }

    /**
     * Replace certifications. Requires permission: programmes.update.
     */
    public function certifications(CertificationsRequest $request, Programme $programme, SyncCertifications $sync): ProgrammeResource
    {
        /** @var list<string> $names */
        $names = array_values((array) $request->validated('certifications'));

        return $this->detail($sync->handle($this->actor($request), $programme, $names));
    }

    /**
     * Replace tags. Requires permission: programmes.update.
     */
    public function tags(TagsRequest $request, Programme $programme, UpdateProgramme $update): ProgrammeResource
    {
        return $this->detail($update->handle($this->actor($request), $programme, [
            'tags' => array_values((array) $request->validated('tags')),
        ]));
    }

    /**
     * Replace the tools text. Requires permission: programmes.update.
     */
    public function tools(ToolsRequest $request, Programme $programme, UpdateProgramme $update): ProgrammeResource
    {
        return $this->detail($update->handle($this->actor($request), $programme, ProgrammeRules::normalise($request->validated())));
    }

    /**
     * Website settings: price display, override, featured flag, syllabus file. Requires permission: programmes.update.
     */
    public function website(WebsiteSettingsRequest $request, Programme $programme, UpdateProgramme $update): ProgrammeResource
    {
        return $this->detail($update->handle(
            $this->actor($request),
            $programme,
            $request->attributesForProgramme(),
            'programme.website_updated',
        ));
    }

    /**
     * What the public page would show with unsaved edits applied. Writes nothing. Requires permission: programmes.update.
     */
    public function preview(PreviewProgrammeRequest $request, Programme $programme, PreviewProgramme $preview): PublicProgrammeResource
    {
        return new PublicProgrammeResource($preview->handle($programme, $request->edits()));
    }

    private function detail(Programme $programme): ProgrammeResource
    {
        return new ProgrammeResource($programme->refresh()->load(ProgrammeController::DETAIL_RELATIONS)->loadCount('cohorts'));
    }
}
