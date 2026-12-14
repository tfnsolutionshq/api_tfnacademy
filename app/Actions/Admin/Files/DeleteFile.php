<?php

declare(strict_types=1);

namespace App\Actions\Admin\Files;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\BlogPost;
use App\Models\ClassroomPost;
use App\Models\MediaAsset;
use App\Models\Programme;
use App\Models\Setting;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\Video;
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

            if (Setting::query()->where('key', 'branding.logo_media_id')->where('value', $media->getKey())->exists()) {
                throw new ConflictHttpException('This file is the academy logo. Replace it in settings before deleting.');
            }

            $inUse = BlogPost::query()->where('cover_media_asset_id', $media->getKey())->exists()
                || Testimonial::query()->where('photo_media_asset_id', $media->getKey())->exists()
                || TalentProfile::query()->where('photo_media_asset_id', $media->getKey())->exists()
                || Video::query()->where('media_asset_id', $media->getKey())->exists()
                || ClassroomPost::query()->where('attachment_media_asset_id', $media->getKey())->exists();

            if ($inUse) {
                throw new ConflictHttpException('This file is used by website content or a classroom post. Replace it there first.');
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
