<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Models\MediaAsset;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Short-lived signed download links. The requesting user's id is part of the signature so the download
 * endpoint can re-check that the user is still active and still holds `media.view-any`.
 */
final class SignedMediaUrl
{
    public function expiry(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->addMinutes((int) config('tfn.uploads.signed_url_minutes', 10));
    }

    public function for(MediaAsset $media, User $user, ?CarbonImmutable $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'admin.files.download',
            $expiresAt ?? $this->expiry(),
            ['media' => $media->getKey(), 'u' => $user->getKey()],
        );
    }
}
