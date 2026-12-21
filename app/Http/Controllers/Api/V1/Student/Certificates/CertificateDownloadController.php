<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Certificates;

use App\Actions\Student\Certificates\ListOwnCertificates;
use App\Http\Controllers\Api\V1\ApiController;
use App\Jobs\Admin\GenerateCertificatePdf;
use App\Models\Certificate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Streams a certificate PDF for a valid signed URL. The signature proves the link was issued to user `u`; this controller
 * re-checks what may have changed: the account is active with no password change pending and still holds the student
 * permissions, and the certificate is still one of that learner's own and still issued (a revoked certificate stops
 * downloading at once). The file is the same private PDF staff download.
 */
class CertificateDownloadController extends ApiController
{
    public function __invoke(Request $request, string $certificate, ListOwnCertificates $own): Response
    {
        $user = User::query()->find((string) $request->query('u'));

        if (! $user instanceof User || ! $user->is_active || $user->must_change_password
            || ! Gate::forUser($user)->allows('student.access') || ! Gate::forUser($user)->allows('student-certificates.view')) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        $found = $own->find($user, $certificate);

        if (! $found instanceof Certificate) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        $disk = Storage::disk((string) config('tfn.private_media_disk', 'local'));

        if ($found->pdf_path === null || ! $disk->exists($found->pdf_path)) {
            // Rendered once, then served. The job is idempotent and this route is throttled.
            GenerateCertificatePdf::dispatch($found->id);

            return response()->json(['message' => 'The PDF is being generated. Try again shortly.'], 202);
        }

        return $disk->download($found->pdf_path, "{$found->number}.pdf", [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
