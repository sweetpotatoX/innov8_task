<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Centralises access to the cached dashboard payload.
 *
 * The cache key and TTL were previously duplicated as inline magic strings
 * across controllers, actions, and jobs. Routing every read and invalidation
 * through this class keeps them in one place.
 */
class DashboardCache
{
    /**
     * Cache key holding the aggregated dashboard payload.
     */
    public const KEY = 'dashboard.data';

    /**
     * Time-to-live, in seconds, for the cached dashboard payload.
     */
    public const TTL = 60;

    /**
     * Return the cached dashboard payload, computing it via the callback on a miss.
     */
    public static function remember(Closure $callback): mixed
    {
        return Cache::remember(self::KEY, self::TTL, $callback);
    }

    /**
     * Invalidate the cached dashboard payload after a state change.
     */
    public static function flush(): void
    {
        Cache::forget(self::KEY);
    }
}
