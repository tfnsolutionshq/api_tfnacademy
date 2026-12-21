<?php

declare(strict_types=1);

namespace App\Actions\Student\Certificates;

use App\Models\Certificate;
use App\Models\User;
use App\Support\CertificateVerifyUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * One issued certificate as its owner sees it. `download_url` is a short-lived signed link, present only once the PDF
 * exists (`pdf_ready`); `verify_url` is the public verification page when one is configured.
 */
final class CertificatePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Certificate $certificate, User $student): array
    {
        $ready = $this->ready($certificate);

        return [
            'id' => $certificate->id,
            'number' => $certificate->number,
            'programme' => $certificate->programme === null ? null : ['id' => $certificate->programme->id, 'name' => $certificate->programme->name],
            'level' => $certificate->level,
            'issued_at' => $certificate->issued_at->utc()->toIso8601String(),
            'pdf_ready' => $ready,
            'download_url' => $ready ? $this->url($certificate, $student) : null,
            'verify_url' => CertificateVerifyUrl::for($certificate->number),
        ];
    }

    public function url(Certificate $certificate, User $student): string
    {
        return URL::temporarySignedRoute(
            'student.signed.certificates.pdf',
            CarbonImmutable::now('UTC')->addMinutes((int) config('tfn.uploads.signed_url_minutes', 10)),
            ['certificate' => $certificate->id, 'u' => $student->id],
        );
    }

    public function ready(Certificate $certificate): bool
    {
        $path = $certificate->pdf_path;

        return $path !== null && Storage::disk((string) config('tfn.private_media_disk', 'local'))->exists($path);
    }
}
