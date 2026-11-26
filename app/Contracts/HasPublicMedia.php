<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Content with one uploaded file that must be publicly reachable only while the content itself is public.
 */
interface HasPublicMedia
{
    public function mediaIdColumn(): string;

    public function publicPathColumn(): string;

    public function isPubliclyLive(): bool;
}
