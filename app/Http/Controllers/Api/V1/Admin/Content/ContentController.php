<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Content;

use App\Actions\Admin\Content\AttachContentMedia;
use App\Actions\Admin\Content\ChangePublication;
use App\Actions\Admin\Content\DeleteContent;
use App\Actions\Admin\Content\SaveContent;
use App\Actions\Admin\Content\Types\ContentType;
use App\Enums\ContentCollection;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Content\ContentMediaRequest;
use App\Http\Requests\Admin\Content\ContentRequest;
use App\Http\Requests\Admin\Content\PublishContentRequest;
use App\Http\Resources\Admin\Content\ContentResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;

/**
 * One controller for blog, stories, talent, careers, FAQs and videos. The collection comes from the route.
 */
class ContentController extends AdminController
{
    /**
     * List records, drafts included. Requires the collection's `view-any` permission.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $type = $this->type($request);

        return $this->paginated($type->query(), $request, $type->definition(), ContentResource::class);
    }

    /**
     * Requires the collection's view permission.
     */
    public function show(Request $request): ContentResource
    {
        return new ContentResource($this->item($request));
    }

    /**
     * Create a draft. Requires the collection's `create` permission.
     */
    public function store(ContentRequest $request, SaveContent $action): JsonResponse
    {
        return $this->created(new ContentResource($action->handle($this->actor($request), $request->type(), $request->validated())));
    }

    /**
     * Requires the collection's `update` permission.
     */
    public function update(ContentRequest $request, SaveContent $action): ContentResource
    {
        return new ContentResource($action->handle($this->actor($request), $request->type(), $request->validated(), $request->item()));
    }

    /**
     * Requires the collection's `publish` permission (`careers.update` for careers).
     */
    public function publish(PublishContentRequest $request, ChangePublication $action): ContentResource
    {
        return new ContentResource($action->handle($this->actor($request), $this->type($request), $this->item($request), true, $request->validated()));
    }

    /**
     * Requires the collection's `publish` permission (`careers.update` for careers).
     */
    public function unpublish(Request $request, ChangePublication $action): ContentResource
    {
        return new ContentResource($action->handle($this->actor($request), $this->type($request), $this->item($request), false));
    }

    /**
     * Requires the collection's `delete` permission.
     */
    public function destroy(Request $request, DeleteContent $action): JsonResponse
    {
        $action->handle($this->actor($request), $this->type($request), $this->item($request));

        return $this->noContent();
    }

    /**
     * Upload or replace the cover, photo or video. Requires the collection's `update` permission.
     */
    public function media(ContentMediaRequest $request, AttachContentMedia $action): ContentResource
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        return new ContentResource($action->handle(
            $this->actor($request),
            $this->type($request),
            $this->item($request),
            $file,
            $request->validated('alt_text'),
        ));
    }

    private function type(Request $request): ContentType
    {
        return ContentType::for(ContentCollection::from((string) $request->route('collection')));
    }

    private function item(Request $request): Model
    {
        $type = $this->type($request);

        return $type->query()->findOrFail((string) $request->route($type->collection()->parameter()));
    }
}
