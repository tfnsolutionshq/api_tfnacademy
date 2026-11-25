<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Support\CertificateVerifyUrl;
use App\Support\MailBrand;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Renders a certificate PDF to private storage. Idempotent.
 */
final class GenerateCertificatePdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly string $certificateId,
    ) {}

    public function handle(): void
    {
        $certificate = Certificate::query()->with('programme')->find($this->certificateId);

        if ($certificate === null || $certificate->status !== CertificateStatus::Valid) {
            return;
        }

        $disk = Storage::disk((string) config('tfn.private_media_disk', 'local'));

        if ($certificate->pdf_path !== null && $disk->exists($certificate->pdf_path)) {
            return;
        }

        $brand = MailBrand::resolve();
        $pdf = Pdf::loadView('pdf.certificate', [
            'certificate' => $certificate,
            'academy' => $brand['name'],
            'color' => $brand['color'],
            'issuedOn' => $certificate->issued_at->setTimezone((string) config('tfn.display_timezone', 'Africa/Lagos'))->format('j F Y'),
            'verifyUrl' => CertificateVerifyUrl::for($certificate->number),
        ])->setPaper('a4', 'landscape');

        $path = 'certificates/'.Str::uuid()->toString().'.pdf';

        if (! $disk->put($path, $pdf->output(), ['visibility' => 'private'])) {
            throw new RuntimeException('Failed to store the certificate PDF.');
        }

        $certificate->forceFill(['pdf_path' => $path])->save();
    }
}
