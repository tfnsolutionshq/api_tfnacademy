<?php

declare(strict_types=1);

namespace App\Actions\Admin\Files;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Storage\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class UploadFile
{
    public function __construct(
        private readonly FileUploadService $uploads,
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, UploadedFile $file, ?string $collection, ?string $altText): MediaAsset
    {
        $media = $this->uploads->store($file, $actor, $collection, $altText);

        try {
            DB::transaction(function () use ($actor, $media): void {
                $this->audit->record(
                    actor: $actor,
                    action: 'file.uploaded',
                    target: $media,
                    metadata: [
                        'mime_type' => $media->mime_type,
                        'size_bytes' => $media->size_bytes,
                        'collection' => $media->collection,
                    ],
                    text: 'Uploaded a file'.($media->original_name !== null ? " ({$media->original_name})" : ''),
                );
            });
        } catch (Throwable $e) {
            Storage::disk($media->disk)->delete($media->path);
            $media->forceDelete();

            throw $e;
        }

        return $media;
    }
}
