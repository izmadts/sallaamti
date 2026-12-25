<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Auth\Concerns\RegistersMinimalUsers;
use App\Http\Controllers\Auth\Concerns\ResolvesSocialLogin;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Models\OtpCode;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OtpCodeMail;
use App\Rules\ValidPhoneNumber;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

// The mobile app's account system — an app account is a web account, so
// every method here ends the same way the web equivalents do (createMinimalUser
// / ResolvesSocialLogin's resolveSocialUser) but issues a Sanctum bearer
// token instead of a session, since a mobile client can't share PHP session
// state across app restarts.
class AuthController extends Controller
{
    use RegistersMinimalUsers, ResolvesSocialLogin;

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', new ValidPhoneNumber(), 'unique:users,phone', new \App\Rules\PhoneNotTaken()],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        if (blank($validated['email'] ?? null) && blank($validated['phone'] ?? null)) {
            throw ValidationException::withMessages(['email' => __('db.An email address or phone number is required.')]);
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'provider' => 'password',
        ]);
        $user->assignRole('member');
        event(new Registered($user));

        // Unlike the phone+OTP path (otpVerify()), this grants a token
        // before proving control of anything — a throwaway email is enough
        // to get in. EnsureEmailVerifiedApi gates the handful of
        // write endpoints a spam account would actually use until this
        // code is entered via emailVerify()/emailResend() below.
        if ($user->email) {
            $this->sendEmailVerificationCode($user, welcome: true);
        }

        return $this->tokenResponse($user, 201);
    }

    /** Step 2 of email verification: check the 6-digit code emailed above. */
    public function emailVerify(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate(['code' => ['required', 'digits:6']]);

        if (!$user->email) {
            throw ValidationException::withMessages(['code' => __('db.There is no email on this account to verify.')]);
        }

        if (!OtpCode::verify($user->email, $validated['code'], 'email_verify')) {
            throw ValidationException::withMessages(['code' => __('db.That code is invalid or has expired.')]);
        }

        $user->email_verified_at = now();
        $user->save();

        return response()->json(['user' => new UserResource($user)]);
    }

    /** Re-send the email verification code — e.g. the first one expired or never arrived. */
    public function emailResend(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user->email) {
            throw ValidationException::withMessages(['email' => __('db.There is no email on this account to verify.')]);
        }

        if ($user->email_verified_at) {
            return response()->json(['message' => __('db.This email is already verified.')]);
        }

        $this->sendEmailVerificationCode($user);

        return response()->json(['message' => __('db.Verification code sent.')]);
    }

    private function sendEmailVerificationCode(User $user, bool $welcome = false): void
    {
        $otp = OtpCode::generateFor($user->email, 'email_verify', $user->id);

        Notification::route('mail', $user->email)->notify(new OtpCodeMail(
            $otp->code,
            subject: 'Verify your Sallaamti email',
            intro: $welcome
                ? 'Welcome to Sallaamti! Please verify your email with the code below:'
                : 'Your email verification code is:',
        ));
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        // Any spelling of the phone, and a counselor-registered client's lead
        // phone too (see App\Support\LoginLookup).
        $user = \App\Support\LoginLookup::withPassword($validated['login'], $validated['password']);

        if (!$user) {
            throw ValidationException::withMessages(['login' => __('db.Those credentials do not match an account.')]);
        }

        if ($user->isDeactivated()) {
            $user->reactivate();
        }

        return $this->tokenResponse($user);
    }

    public function otpRequest(Request $request): JsonResponse
    {
        // Any spelling of the number finds the account (25 Dec 2026: phones are now
        // sent as 03XXXXXXXXX, older accounts may be stored as +92...).
        $user = \App\Support\LoginLookup::userWithPhone((string) $request->input('phone'));
        $purpose = $user ? 'login' : 'registration';

        $request->validate([
            'phone' => ['required', 'string', 'max:20', new ValidPhoneNumber()],
            'email' => ['required', 'email', 'max:255'],
            'name' => [$purpose === 'registration' ? 'required' : 'nullable', 'string', 'max:255'],
        ]);

        $otp = OtpCode::generateFor($request->phone, $purpose, $user?->id);

        Notification::route('mail', $request->email)->notify(new OtpCodeMail($otp->code));

        return response()->json(['purpose' => $purpose]);
    }

    public function otpVerify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20', new ValidPhoneNumber()],
            'code' => ['required', 'digits:6'],
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = \App\Support\LoginLookup::userWithPhone((string) $validated['phone']);
        $purpose = $user ? 'login' : 'registration';

        if (!OtpCode::verify($validated['phone'], $validated['code'], $purpose)) {
            throw ValidationException::withMessages(['code' => __('db.That code is invalid or has expired.')]);
        }

        if (!$user) {
            if (blank($validated['name'] ?? null)) {
                throw ValidationException::withMessages(['name' => __('db.Your name is required to finish registering.')]);
            }

            // This phone number is new, but the email typed alongside it
            // might not be — e.g. they already registered through the
            // email+password screen and are now trying phone+OTP, not
            // realizing it creates a second, disconnected account. Catch it
            // here with a clear message instead of crashing on email's
            // unique constraint or silently creating that duplicate.
            if (User::where('email', $validated['email'])->exists()) {
                throw ValidationException::withMessages([
                    'email' => __('db.An account already exists with that email. Please log in instead — you can then add this phone number to it from your profile.'),
                ]);
            }

            $user = $this->createMinimalUser($validated['name'], $validated['email'], $validated['phone'], provider: 'whatsapp', mustChangePassword: true);
        }

        if (!$user->email) {
            $user->email = $validated['email'];
        }
        if ($user->email === $validated['email'] && !$user->email_verified_at) {
            $user->email_verified_at = now();
        }
        $user->save();

        if ($user->isDeactivated()) {
            $user->reactivate();
        }

        return $this->tokenResponse($user, $purpose === 'registration' ? 201 : 200);
    }

    /**
     * Step 1 of forgot-password: email a 6-digit reset code.
     *
     * Keyed on email rather than phone (unlike otpRequest, which is a
     * phone-first login flow) because that's the one identifier every account
     * here is guaranteed to reach — password-registered and social accounts
     * alike — and it's where the code has to be delivered anyway.
     */
    public function passwordForgot(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if ($user) {
            $otp = OtpCode::generateFor($validated['email'], 'password_reset', $user->id);

            Notification::route('mail', $validated['email'])->notify(new OtpCodeMail(
                $otp->code,
                subject: 'Reset your Sallaamti password',
                intro: 'We received a request to reset your password. Your reset code is:',
            ));
        }

        // Deliberately the same response whether or not that address has an
        // account — varying it would let anyone test which emails are
        // registered here.
        return response()->json([
            'message' => __('db.If that email is registered, we\'ve sent a 6-digit reset code to it.'),
        ]);
    }

    /** Step 2: verify the code and set the new password. */
    public function passwordReset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        if (!OtpCode::verify($validated['email'], $validated['code'], 'password_reset')) {
            throw ValidationException::withMessages(['code' => __('db.That code is invalid or has expired.')]);
        }

        $user = User::where('email', $validated['email'])->first();

        if (!$user) {
            throw ValidationException::withMessages(['email' => __('db.We couldn\'t find an account for that email.')]);
        }

        $user->password = Hash::make($validated['password']);
        // A counselor-set temporary password (or an unguessable random one
        // from a phone+OTP signup) is exactly what someone would be
        // escaping here, so the nag to change it no longer applies, and
        // this is now a real, known password.
        $user->must_change_password = false;
        $user->has_real_password = true;
        $user->save();

        // Resetting a password is the moment you want every other session
        // gone — if someone else was holding a token for this account, this
        // is what locks them out.
        $user->tokens()->delete();

        // Proving control of the account is enough to come back, same as
        // otpVerify treats a successful code.
        if ($user->isDeactivated()) {
            $user->reactivate();
        }

        event(new PasswordReset($user));

        return $this->tokenResponse($user);
    }

    public function socialGoogle(Request $request): JsonResponse
    {
        $request->validate(['id_token' => ['required', 'string']]);

        // Explicit short timeout — this used to rely on Laravel's 30s
        // default, which on shared hosting's small PHP-FPM worker pool means
        // a handful of social logins hitting a slow/unresponsive Google
        // endpoint at once can tie up every worker for up to 30s each,
        // causing 502s for every OTHER visitor too (not just this request) —
        // CPU/memory stay "normal" the whole time since the workers are just
        // idle-waiting on the network, which is what made this hard to spot
        // from server resource graphs alone.
        $info = Http::timeout(8)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $request->id_token])->json();

        // Same DB-setting-overrides-.env pattern as web login's
        // Auth\SocialAuthController::isEnabled() — lets admin update this
        // from Settings > OAuth without server file access.
        $allowedAudiences = array_filter(explode(',', Setting::get('google_mobile_client_ids') ?: ''))
            ?: config('services.google.mobile_client_ids', []);

        if (!$info || !isset($info['sub']) || (!empty($allowedAudiences) && !in_array($info['aud'] ?? null, $allowedAudiences, true))) {
            throw ValidationException::withMessages(['id_token' => __('db.Could not verify this Google sign-in.')]);
        }

        $user = $this->resolveSocialUser('google', $info['sub'], $info['name'] ?? 'Sallaamti User', $info['email'] ?? null);

        return $this->tokenResponse($user, $user->wasRecentlyCreated ? 201 : 200);
    }

    public function socialFacebook(Request $request): JsonResponse
    {
        $request->validate(['access_token' => ['required', 'string']]);

        // Same reasoning as socialGoogle() above — short explicit timeout
        // instead of Laravel's 30s default.
        $info = Http::timeout(8)->get('https://graph.facebook.com/me', [
            'fields' => 'id,name,email',
            'access_token' => $request->access_token,
        ])->json();

        if (!$info || !isset($info['id'])) {
            throw ValidationException::withMessages(['access_token' => __('db.Could not verify this Facebook sign-in.')]);
        }

        $user = $this->resolveSocialUser('facebook', $info['id'], $info['name'] ?? 'Sallaamti User', $info['email'] ?? null);

        return $this->tokenResponse($user, $user->wasRecentlyCreated ? 201 : 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('db.Logged out.')]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => new UserResource($request->user())]);
    }

    private function tokenResponse(User $user, int $status = 200): JsonResponse
    {
        // A freshly created model's in-memory attributes don't reflect
        // column defaults applied at the DB level — User::create() here
        // never passes is_active (defaults to true in the migration), so
        // $user->is_active reads as null, not true, until this refresh.
        // Was previously called AFTER the is_active check below, which
        // made that check see null (falsy) and reject every brand-new
        // registration (register()/otpVerify()/social login) as
        // "deactivated" — nobody could create a mobile account at all.
        $user->refresh();

        // Mirrors EnsureUserIsActiveApi's check, but at the token-issue
        // step — an admin-deactivated account (User::is_active, not the
        // separate self-service deactivated_at above) should never be able
        // to mint a fresh bearer token in the first place, same as it can't
        // log into the website once EnsureUserIsActive catches it.
        if (!$user->is_active) {
            throw ValidationException::withMessages(['account' => __('db.Your account has been deactivated. Please contact support.')]);
        }

        $token = $user->createToken('sallaamti-app')->plainTextToken;

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ], $status);
    }
}
