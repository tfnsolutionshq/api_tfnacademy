<?php

declare(strict_types=1);

namespace App\Observers;

use App\Support\HomeCache;
use Illuminate\Database\Eloquent\Model;

/**
 * Invalidates cached /api/v1/home payloads whenever contributing models change.
 */
final class HomeCacheObserver
{
    public function saved(Model $model): void
    {
        HomeCache::flush();
    }

    public function deleted(Model $model): void
    {
        HomeCache::flush();
    }

    public function restored(Model $model): void
    {
        HomeCache::flush();
    }
}
