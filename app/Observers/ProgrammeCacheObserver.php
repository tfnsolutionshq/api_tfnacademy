<?php

declare(strict_types=1);

namespace App\Observers;

use App\Support\ProgrammeCache;
use Illuminate\Database\Eloquent\Model;

/**
 * Invalidates cached public programme payloads whenever related models change.
 */
final class ProgrammeCacheObserver
{
    public function saved(Model $model): void
    {
        ProgrammeCache::flush();
    }

    public function deleted(Model $model): void
    {
        ProgrammeCache::flush();
    }

    public function restored(Model $model): void
    {
        ProgrammeCache::flush();
    }
}
