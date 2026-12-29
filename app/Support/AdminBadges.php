<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

// The admin sidebar shows 16 "pending" badge counts, and before 25 Dec 2026
// every admin page view ran all 16 count queries again. During the 24-25 Dec
// Cloudflare 504s that was one of the steady loads on the database. Now each
// count is kept for 30 seconds. Saving a Lead or NikahProfile clears them at
// once (see the models' booted()), so the badges an admin acts on
// (calls due, fee payments, verifications) update right away.
class AdminBadges
{
    private const TTL_SECONDS = 30;

    public static function count(string $key, callable $query): int
    {
        return (int) Cache::remember(self::prefix() . $key, self::TTL_SECONDS, $query);
    }

    // Any value (e.g. a list page's status / city counts), kept until a lead
    // or profile changes (same version) or $ttl seconds pass (29 Dec 2026).
    public static function remember(string $key, int $ttl, callable $build): mixed
    {
        return rescue(fn () => Cache::remember(self::prefix() . $key, $ttl, $build), $build, false);
    }

    // Bumps the version so every cached badge is recounted on the next view.
    public static function flush(): void
    {
        rescue(fn () => Cache::forever('admin_badges.version', self::version() + 1), report: false);
    }

    private static function prefix(): string
    {
        return 'admin_badges.v' . self::version() . '.';
    }

    private static function version(): int
    {
        return (int) rescue(fn () => Cache::get('admin_badges.version', 1), 1, false);
    }
}
