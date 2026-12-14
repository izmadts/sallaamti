<?php

namespace App\Support;

use App\Models\NikahProfile;
use Illuminate\Support\Carbon;

/**
 * Owner, 14 Dec 2026: when A sends interest to B, B sees A's photo while
 * deciding (if A allows photo sharing). Sending the interest is A's consent.
 *
 * Only interests sent on or after the moment this rule went live count: the
 * photo-sharing checkbox members ticked before said "after mutual interest is
 * accepted". The migration that adds this rule stores that moment in the
 * nikah_photo_on_interest_from setting; without it the rule is off.
 *
 * Photo sharing itself (allow_photo_sharing) and blocks are checked by the
 * caller (AuthorizesNikahFileAccess).
 */
class NikahPhotoAccess
{
    public static function since(): ?Carbon
    {
        $from = setting('nikah_photo_on_interest_from');

        return $from ? Carbon::parse($from) : null;
    }

    /** Did $owner send $viewer an interest (after the cutoff) that is still open or accepted? */
    public static function sentInterestShowsPhoto(NikahProfile $owner, NikahProfile $viewer): bool
    {
        $since = self::since();
        if (! $since) {
            return false;
        }

        return $owner->sentInterests()
            ->where('receiver_profile_id', $viewer->id)
            ->whereIn('status', ['pending', 'accepted'])
            ->where('created_at', '>=', $since)
            ->exists();
    }
}
