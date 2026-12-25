<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

// Finds the account a person means when they log in with an email or phone
// (owner, 24 Dec 2026: a client a Nikah Counselor registered typed the right
// phone + password and still got "credentials do not match").
//
// Two gaps this closes:
//  1. Phones are stored in whatever shape they were typed: "0345-1234567",
//     "+92 345 1234567", "923451234567" (the NC app's walk-in saves the raw
//     text). Login compared the exact string, so "03451234567" missed them.
//     Now every spelling of the same Pakistani mobile matches.
//  2. A walk-in whose lead also had an email got its account on the EMAIL
//     ("identifier = email ?: phone"), with no phone on the account at all.
//     The client only knows their phone, so a phone login also checks the
//     accounts of leads with that phone.
// The password is still checked against each candidate, so this only finds
// more places to look; it never lets a wrong password in.
class LoginLookup
{
    /** @return Collection<int, User> candidate accounts, most likely first */
    public static function candidates(string $login): Collection
    {
        $login = trim($login);
        if ($login === '') {
            return collect();
        }

        if (str_contains($login, '@')) {
            return User::whereRaw('LOWER(email) = ?', [mb_strtolower($login)])->get();
        }

        $exact = User::where('phone', $login)->get();
        $variants = self::phoneVariants($login);
        if ($variants === []) {
            return $exact;
        }

        $placeholders = implode(',', array_fill(0, count($variants), '?'));
        $clean = fn (string $column) => "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '')";
        $byPhone = User::whereNotNull('phone')->whereRaw($clean('phone') . " IN ({$placeholders})", $variants)->get();

        $viaLead = User::whereIn('id', Lead::query()
            ->whereNotNull('leads.phone')
            ->whereRaw($clean('leads.phone') . " IN ({$placeholders})", $variants)
            ->join('nikah_profiles', 'nikah_profiles.id', '=', 'leads.nikah_profile_id')
            ->select('nikah_profiles.user_id'))->get();

        return $exact->concat($byPhone)->concat($viaLead)->unique('id')->values();
    }

    // The first candidate whose password matches, or null.
    public static function withPassword(string $login, string $password): ?User
    {
        foreach (self::candidates($login) as $user) {
            if ($user->password && Hash::check($password, $user->password)) {
                return $user;
            }
        }

        return null;
    }

    // One stored shape for a new account's phone: a Pakistani mobile as
    // 03XXXXXXXXX (what people type at login), anything else as bare digits.
    public static function normalizePhone(?string $phone): ?string
    {
        $variants = self::phoneVariants((string) $phone);

        return $variants[0] ?? null;
    }

    // Is this number (in any spelling) already on another account?
    public static function phoneTaken(string $phone, ?int $ignoreUserId = null): bool
    {
        $variants = self::phoneVariants($phone);
        if ($variants === []) {
            return false;
        }

        $placeholders = implode(',', array_fill(0, count($variants), '?'));

        return User::whereNotNull('phone')
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') IN ({$placeholders})", $variants)
            ->exists();
    }

    // The account that already has this number, in any spelling.
    public static function userWithPhone(string $phone): ?User
    {
        $variants = self::phoneVariants($phone);
        if ($variants === []) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($variants), '?'));

        return User::whereNotNull('phone')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') IN ({$placeholders})", $variants)
            ->orderBy('id')
            ->first();
    }

    // Every way the same Pakistani mobile is commonly written, digits only:
    // 03451234567 / 923451234567 / 3451234567 (and 00923… typed as such).
    // Anything that isn't a PK mobile just gets its bare digits.
    public static function phoneVariants(string $phone): array
    {
        $digits = preg_replace('/\D/', '', $phone);
        if ($digits === '') {
            return [];
        }

        if (str_starts_with($digits, '0092')) {
            $digits = substr($digits, 2);
        }

        $national = null;
        if (strlen($digits) === 12 && str_starts_with($digits, '923')) {
            $national = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '03')) {
            $national = substr($digits, 1);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '3')) {
            $national = $digits;
        }

        if ($national === null) {
            return [$digits];
        }

        return array_values(array_unique(['0' . $national, '92' . $national, $national, $digits]));
    }
}
