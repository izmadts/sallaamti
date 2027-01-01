<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Rules\ValidPhoneNumber;
use App\Services\ImageOptimizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// The mobile-app side of ProfileController (web). Same fields/validation
// as ProfileUpdateRequest and updateModules() - just JSON in, JSON out,
// and no username/public_bio/PIN/deactivation yet (those stay web-only
// for now; nothing here precludes adding them later).
class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => new UserResource($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', new ValidPhoneNumber(), Rule::unique('users')->ignore($user->id)],
            'gender' => ['nullable', 'in:male,female'],
            'city' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'image', 'max:4096'],
        ]);

        // Locked once set — see the web ProfileController::update()'s
        // identical guard for why (opposite-gender Nikah matching; a real
        // correction goes through an admin instead).
        if ($user->gender !== null) {
            unset($validated['gender']);
        }

        $user->fill($validated);

        if ($request->hasFile('avatar')) {
            $user->avatar = ImageOptimizer::store($request->file('avatar'), 'avatars', 'private', maxDimension: 512);
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        // Same two-way city sync as the web ProfileController — see
        // feedback-cross-profile-field-sync: whichever side already has a
        // value, the other backfills from it without clobbering anything.
        if ($user->isDirty('city') && $user->city) {
            $profile = $user->nikahProfile;
            if ($profile && !$profile->city) {
                $profile->update(['city' => $user->city]);
            }
        }

        return response()->json(['user' => new UserResource($user->fresh())]);
    }

    // Owner, 27 Dec 2026: the Nikah Counselor app's "Help & more" sets the
    // counselor's own picture (DP). Only the picture, nothing else changes.
    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate(['avatar' => ['required', 'image', 'max:4096']]);
        $user = $request->user();

        $old = $user->avatar;
        $user->avatar = ImageOptimizer::store($request->file('avatar'), 'avatars', 'private', maxDimension: 512);
        $user->save();
        if ($old && $old !== $user->avatar) {
            rescue(fn () => \Illuminate\Support\Facades\Storage::disk('private')->delete($old), null, false);
        }

        return response()->json(['message' => __('db.Your picture has been updated.'), 'user' => new UserResource($user->fresh())]);
    }

    /**
     * Google Play account deletion policy (1 Jan 2027): a member deletes their
     * account from inside the app, same as the website (ProfileController::destroy):
     * deactivated now, kept 30 days (logging in again brings it back), then
     * purged by accounts:purge-deactivated. Someone without a password of
     * their own (Google / phone OTP sign-up) types DELETE instead.
     */
    public function deleteAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->has_real_password) {
            $request->validate(['password' => ['required', 'current_password']], [
                'password.required' => __('db.Enter your password to confirm.'),
                'password.current_password' => __('db.The password is incorrect.'),
            ]);
        } else {
            $request->validate(['confirm' => ['required', 'in:DELETE,delete']], [
                'confirm.required' => __('db.Type DELETE to confirm.'),
                'confirm.in' => __('db.Type DELETE to confirm.'),
            ]);
        }

        $user->deactivate();
        rescue(fn () => $user->deviceTokens()->delete(), null, false);
        $user->tokens()->delete();

        return response()->json([
            'message' => __('db.Your account has been deleted. Your data is kept safe for 30 days: log in again in that time to bring it back. After 30 days it is deleted for good.'),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $rules = ['password' => ['required', 'confirmed', Password::defaults()]];

        // Same reasoning as the web PasswordController: a phone+OTP
        // self-signup's stored password is an unguessable random string
        // nobody has ever seen, so there's nothing legitimate to check it
        // against yet.
        if ($user->has_real_password) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $validated = $request->validate($rules);

        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
            'has_real_password' => true,
        ]);

        return response()->json(['user' => new UserResource($user->fresh())]);
    }

    public function updateModules(Request $request): JsonResponse
    {
        $user = $request->user();

        $user->update([
            'nikah_module_enabled' => $request->boolean('nikah_module_enabled'),
            'quran_module_enabled' => $request->boolean('quran_module_enabled'),
            'counseling_module_enabled' => $request->boolean('counseling_module_enabled'),
            'skills_module_enabled' => $request->boolean('skills_module_enabled'),
        ]);

        return response()->json(['user' => new UserResource($user->fresh())]);
    }

    // "Silent" mode — see the notification_sound_enabled migration's own
    // comment. Every notification still sends (database row, badge, push
    // itself); PushNotificationService just tells the device to show it on
    // the no-sound/no-vibration Android channel instead.
    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $user = $request->user();

        $user->update([
            'notification_sound_enabled' => $request->boolean('notification_sound_enabled'),
        ]);

        return response()->json(['user' => new UserResource($user->fresh())]);
    }
}
