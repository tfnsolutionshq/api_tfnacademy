<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates and stores admin uploads (images, PDFs, videos).
 *
 * - The real MIME type is sniffed from the content; the client-supplied name and type are never trusted.
 * - Files are stored under a random UUID name (the original name is kept only as display metadata).
 * - Images are re-encoded, which strips EXIF/GPS metadata.
 * - Default visibility is private; downloads go through short-lived signed URLs.
 */
final class FileUploadService
{
    /**
     * @var array<string, array{kind: string, extension: string}>
     */
    public const ALLOWED = [
        'image/jpeg' => ['kind' => 'image', 'extension' => 'jpg'],
        'image/png' => ['kind' => 'image', 'extension' => 'png'],
        'image/webp' => ['kind' => 'image', 'extension' => 'webp'],
        'application/pdf' => ['kind' => 'pdf', 'extension' => 'pdf'],
        'video/mp4' => ['kind' => 'video', 'extension' => 'mp4'],
        'video/webm' => ['kind' => 'video', 'extension' => 'webm'],
        'video/quicktime' => ['kind' => 'video', 'extension' => 'mov'],
    ];

    public function store(
        UploadedFile $file,
        User $uploader,
        ?string $collection = null,
        ?string $altText = null,
        bool $public = false,
    ): MediaAsset {
        $mime = (string) $file->getMimeType();
        $rule = self::ALLOWED[$mime] ?? null;

        if ($rule === null) {
            throw ValidationException::withMessages([
                'file' => ['This file type is not allowed. Upload a JPG, PNG, WebP, PDF, MP4, WebM or MOV file.'],
            ]);
        }

        $maxKb = (int) config("tfn.uploads.max_kb.{$rule['kind']}", 5120);
        $sizeBytes = (int) $file->getSize();

        if ($sizeBytes > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'file' => ["This {$rule['kind']} is too large. The limit is ".$this->humanSize($maxKb).'.'],
            ]);
        }

        $width = null;
        $height = null;
        $contents = null;

        if ($rule['kind'] === 'image') {
            [$contents, $width, $height] = $this->reencodeImage($file, $mime);
            $sizeBytes = strlen($contents);
        }

        $disk = $public
            ? (string) config('tfn.public_media_disk', 'public')
            : (string) config('tfn.private_media_disk', 'local');

        $folder = $collection !== null && $collection !== '' ? $collection : 'general';
        $path = sprintf('uploads/%s/%s/%s.%s', $folder, now()->format('Y/m'), Str::uuid()->toString(), $rule['extension']);

        $stored = $contents !== null
            ? Storage::disk($disk)->put($path, $contents, ['visibility' => $public ? 'public' : 'private'])
            : Storage::disk($disk)->putFileAs(
                dirname($path),
                $file,
                basename($path),
                ['visibility' => $public ? 'public' : 'private'],
            );

        if ($stored === false) {
            throw ValidationException::withMessages(['file' => ['The file could not be stored. Please try again.']]);
        }

        return MediaAsset::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $this->displayName($file),
            'mime_type' => $mime,
            'size_bytes' => $sizeBytes,
            'width' => $width,
            'height' => $height,
            'alt_text' => $altText,
            'collection' => $collection,
            'uploaded_by' => $uploader->getKey(),
        ]);
    }

    /**
     * @return array{0: string, 1: int, 2: int}
     */
    private function reencodeImage(UploadedFile $file, string $mime): array
    {
        $raw = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($raw);

        if ($info === false) {
            throw ValidationException::withMessages(['file' => ['This image could not be read. Upload a valid JPG, PNG or WebP file.']]);
        }

        [$width, $height] = $info;

        if ($width * $height > (int) config('tfn.uploads.max_image_pixels', 40_000_000)) {
            throw ValidationException::withMessages(['file' => ['This image is too large in pixel dimensions.']]);
        }

        $image = @imagecreatefromstring($raw);

        if ($image === false) {
            throw ValidationException::withMessages(['file' => ['This image could not be read. Upload a valid JPG, PNG or WebP file.']]);
        }

        imagesavealpha($image, true);

        ob_start();
        match ($mime) {
            'image/png' => imagepng($image),
            'image/webp' => imagewebp($image, null, 90),
            default => imagejpeg($image, null, 90),
        };
        $encoded = (string) ob_get_clean();
        imagedestroy($image);

        return [$encoded, $width, $height];
    }

    private function displayName(UploadedFile $file): ?string
    {
        $name = preg_replace('/[^\p{L}\p{N}._ -]+/u', '', basename($file->getClientOriginalName())) ?? '';
        $name = trim($name);

        return $name !== '' ? mb_substr($name, 0, 150) : null;
    }

    private function humanSize(int $kb): string
    {
        return $kb >= 1024 ? round($kb / 1024, 1).' MB' : $kb.' KB';
    }
}
