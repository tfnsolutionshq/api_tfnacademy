<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Facades\Cache;

/**
 * Cache helper for public programme endpoints with tag-based invalidation and
 * a versioned-key fallback for non-taggable cache stores (e.g. database, file).
 */
final class ProgrammeCache
{
    public const TAG = 'programmes';

    private const VERSION_KEY = 'cache_version:programmes';

    private const DEFAULT_TTL_SECONDS = 3600;

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public static function remember(string $key, Closure $callback, ?int $ttlSeconds = null): mixed
    {
        $ttl = $ttlSeconds ?? self::DEFAULT_TTL_SECONDS;

        if (Cache::getStore() instanceof TaggableStore) {
            return Cache::tags([self::TAG])->remember($key, $ttl, $callback);
        }

        $version = self::currentVersion();

        return Cache::remember(sprintf('programmes:v%d:%s', $version, $key), $ttl, $callback);
    }

    public static function flush(): void
    {
        if (Cache::getStore() instanceof TaggableStore) {
            Cache::tags([self::TAG])->flush();

            return;
        }

        $next = self::currentVersion() + 1;
        Cache::forever(self::VERSION_KEY, $next);
    }

    private static function currentVersion(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }
}
