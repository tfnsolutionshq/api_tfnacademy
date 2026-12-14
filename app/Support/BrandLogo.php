<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\MediaAsset;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The academy logo is public, but uploads are private. A separate public copy is kept under `branding/`, so
 * publishing or withdrawing website content that uses the same file cannot remove the logo.
 */
final class BrandLogo
{
    /**
     * Makes the public copy of the new logo and removes the previous one. Safe to repeat.
     */
    public static function publish(?string $mediaId, ?string $previousId): void
    {
        $disk = self::disk();

        if ($mediaId !== null) {
            $media = MediaAsset::query()->findOrFail($mediaId);

            if (! $disk->exists(self::path($media))) {
                $stream = Storage::disk($media->disk)->readStream($media->path);

                if ($stream === null || ! $disk->writeStream(self::path($media), $stream, ['visibility' => 'public'])) {
                    throw new RuntimeException("Could not publish logo file [{$media->id}].");
                }

                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        if ($previousId !== null && $previousId !== $mediaId) {
            $previous = MediaAsset::query()->withTrashed()->find($previousId);

            if ($previous !== null) {
                $disk->delete(self::path($previous));
            }
        }
    }

    public static function url(?string $mediaId): ?string
    {
        $media = $mediaId === null ? null : MediaAsset::query()->find($mediaId);

        if ($media === null || ! self::disk()->exists(self::path($media))) {
            return null;
        }

        return self::disk()->url(self::path($media));
    }

    private static function path(MediaAsset $media): string
    {
        return 'branding/'.basename($media->path);
    }

    private static function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk((string) config('tfn.public_media_disk', 'public'));

        return $disk;
    }
}
