<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\HasPublicMedia;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Keeps uploads private until their content is public. The master copy stays on the private disk; a copy on the
 * public disk exists only while the content is live, and the public path column is set only then.
 * Rows whose path was set without an upload (seeded or external URLs) are left untouched.
 */
final class PublicMediaObserver
{
    public function saving(Model&HasPublicMedia $model): void
    {
        $mediaId = $model->getAttribute($model->mediaIdColumn());

        if ($mediaId === null) {
            if ($model->getOriginal($model->mediaIdColumn()) !== null) {
                $model->setAttribute($model->publicPathColumn(), null);
            }

            return;
        }

        $model->setAttribute(
            $model->publicPathColumn(),
            $model->isPubliclyLive() ? $this->media((string) $mediaId)?->path : null,
        );
    }

    public function saved(Model&HasPublicMedia $model): void
    {
        $current = $model->getAttribute($model->mediaIdColumn());
        $previous = $model->getOriginal($model->mediaIdColumn());
        $live = $model->isPubliclyLive();

        DB::afterCommit(function () use ($current, $previous, $live): void {
            if ($previous !== null && $previous !== $current) {
                $this->withdraw((string) $previous);
            }

            if ($current === null) {
                return;
            }

            if ($live) {
                $this->expose((string) $current);
            } else {
                $this->withdraw((string) $current);
            }
        });
    }

    public function deleted(Model&HasPublicMedia $model): void
    {
        $current = $model->getAttribute($model->mediaIdColumn());

        if ($current !== null) {
            DB::afterCommit(fn () => $this->withdraw((string) $current));
        }
    }

    private function media(string $id): ?MediaAsset
    {
        return MediaAsset::query()->withTrashed()->find($id);
    }

    private function publicDisk(): string
    {
        return (string) config('tfn.public_media_disk', 'public');
    }

    private function expose(string $mediaId): void
    {
        $media = $this->media($mediaId);

        if ($media === null || $media->disk === $this->publicDisk()) {
            return;
        }

        $target = Storage::disk($this->publicDisk());

        if ($target->exists($media->path)) {
            return;
        }

        $stream = Storage::disk($media->disk)->readStream($media->path);

        if ($stream === null || ! $target->writeStream($media->path, $stream, ['visibility' => 'public'])) {
            throw new RuntimeException("Could not publish media file [{$media->id}].");
        }

        if (is_resource($stream)) {
            fclose($stream);
        }
    }

    private function withdraw(string $mediaId): void
    {
        $media = $this->media($mediaId);

        // Never delete the master copy.
        if ($media === null || $media->disk === $this->publicDisk()) {
            return;
        }

        Storage::disk($this->publicDisk())->delete($media->path);
    }
}
