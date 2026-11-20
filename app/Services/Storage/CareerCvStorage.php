<?php

declare(strict_types=1);

namespace App\Services\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores uploaded career application CVs on the configured private disk
 * using random UUID filenames.
 */
final class CareerCvStorage
{
    private const DIRECTORY = 'careers/cvs';

    /**
     * @var list<string>
     */
    private const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx'];

    public function store(UploadedFile $file): string
    {
        $extension = $this->resolveSafeExtension($file);
        $filename = sprintf('%s.%s', Str::uuid()->toString(), $extension);
        $path = self::DIRECTORY.'/'.$filename;
        $disk = (string) config('filesystems.default', 'local');

        $stored = Storage::disk($disk)->put($path, $file->getContent(), ['visibility' => 'private']);
        if (! $stored) {
            throw new RuntimeException('Failed to store CV document.');
        }

        return $path;
    }

    private function resolveSafeExtension(UploadedFile $file): string
    {
        $guessed = strtolower((string) $file->guessExtension());
        if (in_array($guessed, self::ALLOWED_EXTENSIONS, true)) {
            return $guessed;
        }

        $client = strtolower($file->getClientOriginalExtension());
        if (in_array($client, self::ALLOWED_EXTENSIONS, true)) {
            return $client;
        }

        return 'bin';
    }
}
