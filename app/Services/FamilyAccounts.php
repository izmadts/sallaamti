<?php

namespace App\Services;

use App\Models\User;
use App\Rules\ValidPhoneNumber;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Make a profile for my son/daughter" (owner, 12 Dec 2026).
 *
 * One nikah profile per account stays the rule, so a parent makes a separate
 * account for each child (users.guardian_user_id points at the parent) and
 * manages it by switching into it: the app swaps to a token for the child's
 * account, the website logs the parent into it with a "switch back" banner.
 * The child's own email/phone is optional; without one, the account is used
 * only through the parent. The child's push notifications are copied to the
 * parent (PushNotificationService).
 */
class FamilyAccounts
{
    public const MAX_CHILDREN = 10;

    /** Accounts this person may make children for: not a child account itself. */
    public function canAddChildren(User $guardian): bool
    {
        return $guardian->guardian_user_id === null;
    }

    public function manages(User $guardian, User $child): bool
    {
        return (int) $child->guardian_user_id === (int) $guardian->id;
    }

    /** @param array<string, mixed> $input name, gender, email?, phone? */
    public function createChild(User $guardian, array $input): User
    {
        if (! $this->canAddChildren($guardian)) {
            throw ValidationException::withMessages(['name' => __('db.A son or daughter account cannot add more profiles. Switch back to the parent account first.')]);
        }

        if ($guardian->wards()->count() >= self::MAX_CHILDREN) {
            throw ValidationException::withMessages(['name' => __('db.You have reached the limit of :count son/daughter profiles.', ['count' => self::MAX_CHILDREN])]);
        }

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'in:male,female'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', new ValidPhoneNumber, 'unique:users,phone', new \App\Rules\PhoneNotTaken()],
        ], [], [
            'name' => __('db.Name'),
            'gender' => __('db.Gender'),
            'email' => __('db.Email'),
            'phone' => __('db.Phone'),
        ])->validate();

        $child = User::create([
            'name' => $data['name'],
            'gender' => $data['gender'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'city' => $guardian->city,
            // Nobody knows this password: the parent switches in, and the
            // child (if they have an email/phone) can use "forgot password".
            'password' => Hash::make(Str::random(40)),
            'has_real_password' => false,
            'provider' => 'guardian',
            'nikah_module_enabled' => true,
        ]);

        // guardian_user_id is deliberately not mass-assignable.
        $child->forceFill([
            'guardian_user_id' => $guardian->id,
            // The parent vouches for it; nothing is ever emailed to verify.
            'email_verified_at' => $child->email ? now() : null,
        ])->save();

        $child->assignRole('member');

        return $child->refresh();
    }

    /** Short summary of a child account for lists. */
    public function summary(User $child): array
    {
        $profile = $child->nikahProfile;

        return [
            'id' => $child->id,
            'name' => $child->name,
            'gender' => $child->gender,
            'email' => $child->email,
            'phone' => $child->phone,
            'has_nikah_profile' => (bool) $profile,
            'verification_status' => $profile?->verification_status,
            'payment_status' => $profile?->payment_status,
        ];
    }

    /**
     * The guardian details a child's new nikah profile starts with, so the
     * parent doesn't type their own name and phone again. Editable later.
     */
    public function guardianDefaults(User $child): array
    {
        $guardian = $child->guardian;
        if (! $guardian) {
            return [];
        }

        return array_filter([
            'guardian_name' => $guardian->name,
            'guardian_contact' => $guardian->phone,
            'guardian_relation' => match ($guardian->gender) {
                'male' => 'Father',
                'female' => 'Mother',
                default => null,
            },
        ]);
    }
}
