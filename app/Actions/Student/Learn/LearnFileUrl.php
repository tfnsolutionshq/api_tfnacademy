<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Short-lived signed link to a private item file. The signature carries the user and enrolment it was issued to; the
 * download route checks them again (see StudentFileDownloadController).
 */
final class LearnFileUrl
{
    public function expiry(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->addMinutes((int) config('tfn.uploads.signed_url_minutes', 10));
    }

    public function for(ModuleItem $item, Enrolment $enrolment, User $student, ?CarbonImmutable $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'student.signed.learn.file',
            $expiresAt ?? $this->expiry(),
            ['item' => $item->id, 'u' => $student->id, 'e' => $enrolment->id],
        );
    }
}
