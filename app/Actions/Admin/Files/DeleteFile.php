<?php

declare(strict_types=1);

namespace App\Actions\Admin\Files;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\MediaAsset;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class DeleteFile
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, MediaAsset $media): void
    {
        DB::transaction(function () use ($actor, $media): void {
            $media = MediaAsset::query()->whereKey($media->getKey())->lockForUpdate()->firstOrFail();

            if ($media->siteSlots()->exists()) {
                throw new ConflictHttpException('This file is used by a site slot. Replace it there before deleting.');
            }

            if (Programme::query()->where('syllabus_media_asset_id', $media->getKey())->exists()) {
                throw new ConflictHttpException('This file is a programme syllabus. Replace it there before deleting.');
            }

            $media->delete();

            $this->audit->record(
                actor: $actor,
                action: 'file.deleted',
                target: $media,
                metadata: ['path' => $media->path, 'collection' => $media->collection],
                text: 'Deleted a file'.($media->original_name !== null ? " ({$media->original_name})" : ''),
            );

            Storage::disk($media->disk)->delete($media->path);
        });
    }
}
