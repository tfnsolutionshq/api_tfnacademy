<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Facades\Cache;

/**
 * Cache helper for the aggregated /api/v1/home endpoint with tag-based invalidation
 * and a versioned-key fallback for non-taggable cache stores.
 */
final class HomeCache
{
    public const TAG = 'home';

    private const VERSION_KEY = 'cache_version:home';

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

        return Cache::remember(sprintf('home:v%d:%s', $version, $key), $ttl, $callback);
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
