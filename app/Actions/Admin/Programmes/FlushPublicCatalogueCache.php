<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Support\HomeCache;
use App\Support\ProgrammeCache;
use Illuminate\Support\Facades\DB;

/**
 * Model observers flush while the transaction is still open; flush again after commit so a concurrent
 * public read cannot leave pre-commit data cached.
 */
final class FlushPublicCatalogueCache
{
    public static function afterCommit(): void
    {
        DB::afterCommit(static function (): void {
            ProgrammeCache::flush();
            HomeCache::flush();
        });
    }
}
