<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

// A member's unread notification count, kept for a minute. The member app
// asks for it often (on 26 Dec 2026 /api/v1/notifications/unread-count was
// the busiest URL on the server, ~1,000 calls a day), so most asks are
// answered from the cache. A new notification or marking any read clears it,
// so the badge is never more than a minute behind.
class UnreadNotifications
{
    public const TTL_SECONDS = 60;

    public static function key(int $userId): string
    {
        return 'unread-notifications:'.$userId;
    }

    public static function count(User $user): int
    {
        return (int) rescue(
            fn () => Cache::remember(self::key($user->id), self::TTL_SECONDS, fn () => $user->unreadNotifications()->count()),
            fn () => $user->unreadNotifications()->count(),
            false
        );
    }

    public static function forget(int $userId): void
    {
        rescue(fn () => Cache::forget(self::key($userId)), null, false);
    }
}
