<?php

declare(strict_types=1);

namespace App\Actions\Admin\Inbox;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\CareerApplication;
use App\Models\InboxRequest;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a career applicant's CV from private storage. Every download is audited: a CV is personal data.
 */
final class DownloadCareerCv
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, InboxRequest $request): StreamedResponse
    {
        $source = $request->source()->first();
        $path = $source instanceof CareerApplication ? $source->cv_path : null;
        // Same disk the public upload writes to (CareerCvStorage).
        $disk = Storage::disk((string) config('filesystems.default', 'local'));

        abort_if($path === null || ! $disk->exists($path), 404);

        $this->audit->record($actor, 'request.cv_downloaded', $request, [], "Downloaded the CV for {$request->reference}", AuditKind::Request);

        return $disk->download($path, $request->reference.'-cv.'.pathinfo($path, PATHINFO_EXTENSION));
    }
}
