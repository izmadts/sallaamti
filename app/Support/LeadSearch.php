<?php

namespace App\Support;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// NC smart search (owner, 29 Dec 2026: "NC ko bari dikkat ho rahi hai").
// One search for Admin > Leads, the NC web panel and the NC app:
// - a number in any form (0300-1234567, 0300 1234567, +92 300 1234567,
//   923001234567, 3001234567) finds the lead by phone_key (last 10 digits);
//   a part of a number (4+ digits, e.g. the last 4) finds it too;
// - "#1234" is a lead # or a Nikah profile #; a bare number also tries the profile #;
// - words search name, email and city.
class LeadSearch
{
    public static function apply(Builder $query, ?string $text): Builder
    {
        $text = trim((string) $text);
        if ($text === '') {
            return $query;
        }

        // "#1234": a lead number or a profile number.
        if (preg_match('/^#\s*(\d+)$/', $text, $m)) {
            $id = (int) $m[1];

            return $query->where(fn ($q) => $q->where('leads.id', $id)->orWhere('nikah_profile_id', $id));
        }

        $digits = preg_replace('/\D+/', '', $text);
        $looksLikeNumber = preg_match('/^[\d\s\-\+\(\)\.]+$/', $text) === 1;

        if ($looksLikeNumber && strlen($digits) >= 4) {
            return $query->where(function ($q) use ($digits) {
                if (strlen($digits) >= 10) {
                    $q->where('phone_key', substr($digits, -10));
                } else {
                    // A part of the number: the key has no leading 0 / 92.
                    $part = ltrim($digits, '0');
                    $q->where('phone_key', 'like', '%' . ($part !== '' ? $part : $digits) . '%');
                }
                if (strlen($digits) <= 7) {
                    $q->orWhere('nikah_profile_id', (int) $digits);
                }
            });
        }

        // A short bare number (1-3 digits) is a profile # (as before), or part of a phone.
        if ($looksLikeNumber && $digits !== '' && $digits === $text) {
            return $query->where(fn ($q) => $q->where('nikah_profile_id', (int) $digits)
                ->orWhere('phone', 'like', '%' . $digits . '%'));
        }

        $like = '%' . addcslashes($text, '%_\\') . '%';

        return $query->where(fn ($q) => $q->where('name', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('city', 'like', $like)
            ->orWhere('phone', 'like', $like));
    }

    /** Fills phone_key on leads where it is missing or out of date. Returns how many changed. */
    public static function fillPhoneKeys(bool $dryRun = false): int
    {
        $changed = 0;
        DB::table('leads')->select('id', 'phone', 'phone_key')->orderBy('id')
            ->chunkById(500, function ($rows) use (&$changed, $dryRun) {
                foreach ($rows as $row) {
                    $key = Lead::phoneKey($row->phone);
                    if ($key !== $row->phone_key) {
                        $changed++;
                        if (! $dryRun) {
                            DB::table('leads')->where('id', $row->id)->update(['phone_key' => $key]);
                        }
                    }
                }
            });

        return $changed;
    }
}
