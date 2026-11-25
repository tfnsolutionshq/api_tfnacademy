<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Files\DeleteFile;
use App\Actions\Admin\Files\ListFiles;
use App\Actions\Admin\Files\UploadFile;
use App\Http\Requests\Admin\Files\UploadFileRequest;
use App\Http\Resources\Admin\MediaAssetResource;
use App\Models\DataExport;
use App\Models\MediaAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;

class FileController extends AdminController
{
    /**
     * List uploaded files. Requires permission: media.view-any.
     */
    public function index(Request $request, ListFiles $listFiles): AnonymousResourceCollection
    {
        return $this->paginated($listFiles->query(), $request, $listFiles->definition(), MediaAssetResource::class);
    }

    /**
     * Show a file with a short-lived signed download URL. Requires permission: media.view-any.
     */
    public function show(MediaAsset $media): MediaAssetResource
    {
        $this->hideExports($media);

        return new MediaAssetResource($media);
    }

    /**
     * Upload an image, PDF or video to private storage. Requires permission: media.upload.
     */
    public function store(UploadFileRequest $request, UploadFile $uploadFile): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $media = $uploadFile->handle(
            $this->actor($request),
            $file,
            $request->validated('collection'),
            $request->validated('alt_text'),
        );

        return $this->created(new MediaAssetResource($media));
    }

    /**
     * Delete a file (409 when a site slot still uses it). Requires permission: media.delete.
     */
    public function destroy(Request $request, MediaAsset $media, DeleteFile $deleteFile): JsonResponse
    {
        $this->hideExports($media);
        $deleteFile->handle($this->actor($request), $media);

        return $this->noContent();
    }

    private function hideExports(MediaAsset $media): void
    {
        abort_if($media->collection === DataExport::COLLECTION, 404);
    }
}
