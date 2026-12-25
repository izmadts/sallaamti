<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait RegistersMinimalUsers
{
    protected function createMinimalUser(string $name, ?string $email, ?string $phone, ?string $password = null, string $provider = 'password', bool $mustChangePassword = false): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make($password ?? Str::random(40)),
            'provider' => $provider,
            // No real password was ever chosen/known when $password is
            // omitted — the stored one is an unguessable random string, so
            // there's nothing legitimate a "current password" field could
            // ever check against for this account yet.
            'has_real_password' => $password !== null,
            'must_change_password' => $mustChangePassword,
        ]);

        $user->assignRole('member');

        event(new Registered($user));

        return $user;
    }

    // Live log, 24-25 Dec 2026: a Nikah Counselor application whose mobile
    // number was already on a member account (under another email) tried to
    // create a second account with the same phone and failed with a 500 on
    // users_phone_unique, again on every retry. Returns the account the
    // applicant already has: by email as before, else by phone (any
    // spelling). A phone match counts only when the password typed on the
    // form is that account's password, so nobody can attach an application
    // to someone else's number. A wrong password gets a clear form error.
    protected function existingApplicantAccount(string $email, string $phone, string $password): ?User
    {
        $byEmail = User::where('email', $email)->first();
        if ($byEmail) {
            return $byEmail;
        }

        $byPhone = \App\Support\LoginLookup::userWithPhone($phone);
        if (!$byPhone) {
            return null;
        }

        if (!$byPhone->password || !Hash::check($password, $byPhone->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'mobile_number' => __('db.This mobile number already has a Sallaamti account. Enter that account\'s password here, or use a different number.'),
            ]);
        }

        return $byPhone;
    }

    // Same charset the "Client Login Password" Blade sections already
    // generate client-side (see admin/leads/show.blade.php and matchmaker/
    // clients/show.blade.php's 🎲 Generate button) — no ambiguous-looking
    // characters (no 0/O, 1/l/I), since this gets read off a phone screen
    // and typed/copy-pasted by a counselor handing it to a client over
    // WhatsApp. Shared here so both the web walk-in wizard (finalize()) and
    // the mobile walk-in API (ClientProfileController::store()) generate a
    // real, visible temp password the same way instead of each inventing
    // their own.
    protected function generateTempPassword(int $length = 10): string
    {
        $chars = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $password;
    }
}
