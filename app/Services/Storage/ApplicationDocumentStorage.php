<?php

declare(strict_types=1);

namespace App\Services\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores uploaded application supporting documents on the configured private disk
 * using random UUID filenames and stripping EXIF metadata from images.
 */
final class ApplicationDocumentStorage
{
    private const DIRECTORY = 'applications/documents';

    /**
     * @var list<string>
     */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * @var list<string>
     */
    private const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'];

    public function store(UploadedFile $file): string
    {
        $extension = $this->resolveSafeExtension($file);
        $filename = sprintf('%s.%s', Str::uuid()->toString(), $extension);
        $path = self::DIRECTORY.'/'.$filename;
        $disk = (string) config('filesystems.default', 'local');

        $contents = $this->readSanitizedContents($file, $extension);

        $stored = Storage::disk($disk)->put($path, $contents, ['visibility' => 'private']);
        if (! $stored) {
            throw new RuntimeException('Failed to store supporting document.');
        }

        return $path;
    }

    private function resolveSafeExtension(UploadedFile $file): string
    {
        $guessed = strtolower((string) $file->guessExtension());
        if (in_array($guessed, self::ALLOWED_EXTENSIONS, true)) {
            return $guessed === 'jpeg' ? 'jpg' : $guessed;
        }

        $client = strtolower($file->getClientOriginalExtension());
        if (in_array($client, self::ALLOWED_EXTENSIONS, true)) {
            return $client === 'jpeg' ? 'jpg' : $client;
        }

        return 'bin';
    }

    private function readSanitizedContents(UploadedFile $file, string $extension): string
    {
        $raw = $file->getContent();

        if (! in_array($extension, self::IMAGE_EXTENSIONS, true) || ! function_exists('imagecreatefromstring')) {
            return $raw;
        }

        $image = @imagecreatefromstring($raw);
        if ($image === false) {
            return $raw;
        }

        ob_start();
        try {
            match ($extension) {
                'png' => $this->outputPng($image),
                'webp' => $this->outputWebp($image),
                default => imagejpeg($image, null, 90),
            };
            $sanitized = ob_get_clean();
        } finally {
            imagedestroy($image);
        }

        if (is_string($sanitized) && $sanitized !== '') {
            return $sanitized;
        }

        return $raw;
    }

    private function outputPng(\GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagepng($image);
    }

    private function outputWebp(\GdImage $image): void
    {
        if (function_exists('imagewebp')) {
            imagewebp($image, null, 90);

            return;
        }

        imagejpeg($image, null, 90);
    }
}
