<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\NikahProfile;
use Illuminate\Support\Collection;

/**
 * Nikah profiles that probably belong to a lead that isn't linked yet: same
 * phone (account or guardian number, any way of writing it) or same email.
 * Owner, 26 Dec 2026: "profile khud dhoondhne wala bana do", so the office
 * doesn't have to look up a profile ID for the "Link it" box by hand.
 */
class ProfileSuggestions
{
    /** @return Collection<int, array{profile: NikahProfile, why: string, linked_lead_id: ?int}> */
    public static function forLead(Lead $lead, int $limit = 5): Collection
    {
        if ($lead->nikah_profile_id) {
            return collect();
        }

        $digits = preg_replace('/\D+/', '', (string) $lead->phone);
        $tail = strlen($digits) >= 10 ? substr($digits, -10) : null;
        $email = trim((string) $lead->email);

        if (!$tail && $email === '') {
            return collect();
        }

        $profiles = NikahProfile::query()
            ->with('user:id,name,phone,email,gender')
            ->where(function ($q) use ($tail, $email) {
                if ($tail) {
                    $q->orWhereHas('user', fn ($u) => $u->where('phone', 'like', '%' . $tail))
                        ->orWhere('guardian_contact', 'like', '%' . $tail);
                }
                if ($email !== '') {
                    $q->orWhereHas('user', fn ($u) => $u->where('email', $email));
                }
            })
            ->latest()
            ->limit($limit)
            ->get();

        $linked = Lead::whereIn('nikah_profile_id', $profiles->pluck('id'))->pluck('id', 'nikah_profile_id');

        return $profiles->map(function (NikahProfile $p) use ($tail, $email, $linked) {
            $userTail = substr(preg_replace('/\D+/', '', (string) $p->user?->phone), -10);
            $why = match (true) {
                $tail && $userTail === $tail => 'Same phone',
                $tail && str_ends_with(preg_replace('/\D+/', '', (string) $p->guardian_contact), $tail) => 'Same guardian phone',
                default => 'Same email',
            };

            return ['profile' => $p, 'why' => $why, 'linked_lead_id' => $linked[$p->id] ?? null];
        });
    }
}
