<?php

declare(strict_types=1);

namespace App\Observers;

use App\Support\HomeCache;
use App\Support\ProgrammeCache;
use Illuminate\Database\Eloquent\Model;

/**
 * Invalidates cached public programme and home payloads whenever related models change.
 */
final class ProgrammeCacheObserver
{
    public function saved(Model $model): void
    {
        ProgrammeCache::flush();
        HomeCache::flush();
    }

    public function deleted(Model $model): void
    {
        ProgrammeCache::flush();
        HomeCache::flush();
    }

    public function restored(Model $model): void
    {
        ProgrammeCache::flush();
        HomeCache::flush();
    }
}
