<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Learning;

use App\Actions\Admin\Learning\DeleteModuleItem;
use App\Actions\Admin\Learning\ListModuleItems;
use App\Actions\Admin\Learning\ReorderItems;
use App\Actions\Admin\Learning\SaveModuleItem;
use App\Actions\Admin\Learning\SetItemPublished;
use App\Actions\Admin\Learning\UpdateModuleSettings;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Learning\ReorderItemsRequest;
use App\Http\Requests\Admin\Learning\SaveItemRequest;
use App\Http\Requests\Admin\Learning\UpdateModuleRequest;
use App\Http\Resources\Admin\Learning\ModuleItemResource;
use App\Http\Resources\Admin\Learning\ModuleSettingsResource;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Authoring of the learning content students see: module publishing and unlock week, and the items inside a module.
 */
class LearningContentController extends AdminController
{
    /**
     * Publish or hide a module, and set the week it opens. Requires permission: programmes.update.
     */
    public function updateModule(UpdateModuleRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, UpdateModuleSettings $update): ModuleSettingsResource
    {
        /** @var array{is_published?: bool, unlock_week?: int|null} $changes */
        $changes = $request->validated();

        return new ModuleSettingsResource($update->handle($this->actor($request), $module, $changes));
    }

    /**
     * Items of a module, drafts included. Requires permission: programmes.view.
     */
    public function index(Request $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ListModuleItems $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query($module), $request, $list->definition(), ModuleItemResource::class);
    }

    /**
     * Add an item (created as a draft unless `is_published` is sent). Requires permission: programmes.update.
     */
    public function store(SaveItemRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, SaveModuleItem $save): JsonResponse
    {
        $item = $save->create($this->actor($request), $programme, $module, $request->validated());

        return (new ModuleItemResource($item))->response()->setStatusCode(201);
    }

    /**
     * Requires permission: programmes.update.
     */
    public function update(SaveItemRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, SaveModuleItem $save): ModuleItemResource
    {
        return new ModuleItemResource($save->update($this->actor($request), $programme, $item, $request->validated()));
    }

    /**
     * Refused (409) once a learner has completed it or submitted to it; unpublish instead. Requires permission:
     * programmes.update.
     */
    public function destroy(Request $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, DeleteModuleItem $delete): JsonResponse
    {
        $delete->handle($this->actor($request), $item);

        return response()->json(null, 204);
    }

    /**
     * Requires permission: programmes.update.
     */
    public function publish(Request $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, SetItemPublished $publish): ModuleItemResource
    {
        return new ModuleItemResource($publish->handle($this->actor($request), $item, true));
    }

    /**
     * Requires permission: programmes.update.
     */
    public function unpublish(Request $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ModuleItem $item, SetItemPublished $publish): ModuleItemResource
    {
        return new ModuleItemResource($publish->handle($this->actor($request), $item, false));
    }

    /**
     * List every item of the module in the new order. Requires permission: programmes.update.
     */
    public function reorder(ReorderItemsRequest $request, Programme $programme, ProgrammeLevel $level, LevelModule $module, ReorderItems $reorder, ListModuleItems $list): AnonymousResourceCollection
    {
        /** @var list<string> $ids */
        $ids = $request->validated('item_ids');
        $reorder->handle($this->actor($request), $module, $ids);

        return ModuleItemResource::collection($list->query($module)->orderBy('sort_order')->orderBy('id')->get());
    }
}
