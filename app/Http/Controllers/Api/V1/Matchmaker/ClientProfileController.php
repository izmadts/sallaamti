<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Api\V1\NikahProfileController;
use App\Http\Controllers\Auth\Concerns\RegistersMinimalUsers;
use App\Http\Controllers\Concerns\SubmitsNikahPayment;
use App\Http\Controllers\Concerns\ValidatesNikahProfile;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Services\ImageOptimizer;
use App\Support\CustomerService;
use App\Support\LoginLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Stateless mobile counterpart to Admin\NikahProfileWizardController's
// session-backed 7-step wizard, scoped by Lead instead of $user->nikahProfile
// — mirrors Api\V1\NikahProfileController's own single-partial-upsert
// pattern exactly (see that controller's class docblock), since a
// bearer-token client has no PHP session to persist step state in between
// screens either way.
class ClientProfileController extends Controller
{
    use RegistersMinimalUsers, SubmitsNikahPayment, ValidatesNikahProfile;

    // Guardian moved to step 3 of the shared wizard (12 Dec 2026).
    private const CREATION_REQUIRED = ['date_of_birth', 'city'];

    // NC app builds from here send X-App-Build and show the shared wizard.
    public const SHARED_WIZARD_FROM_BUILD = 22;

    private function sharedWizard(): bool
    {
        return (int) request()->header('X-App-Build', 0) >= self::SHARED_WIZARD_FROM_BUILD;
    }

    // Hard security boundary, not just a client-side omission: a Nikah
    // Counselor must never be able to submit a client's CNIC or photo
    // through this walk-in endpoint, under any circumstances, even via a
    // raw API call that bypasses the app's UI entirely. Stripped from the
    // request before $submittedKeys is ever built, so no rule ever exists
    // for these keys and nothing in $validated can carry them through -
    // the file-upload branch that used to store cnic_front_image/
    // cnic_back_image/photo was removed for the same reason. CNIC/photo
    // are collected only when the client uploads them themselves, later,
    // through their own authenticated session (Api\V1\NikahProfileController).
    private const NC_FORBIDDEN_FIELDS = ['cnic_number', 'cnic_front_image', 'cnic_back_image', 'photo', 'allow_photo_sharing'];

    private const FIELD_LABELS = [
        'date_of_birth' => 'Date of Birth',
        'city' => 'City',
        'guardian_name' => 'Guardian Name',
        'guardian_contact' => 'Guardian Contact Number',
        'identifier' => 'Email or Phone',
    ];

    private function fieldLabel(string $field): string
    {
        return __('db.'.(self::FIELD_LABELS[$field] ?? $field));
    }

    private function authorizeLead(Lead $lead): void
    {
        if (auth()->user()->hasRole('admin') || auth()->user()->can('leads.manage')) {
            return;
        }
        // Owner, 29 Dec 2026: customer service edits any client's existing
        // Nikah profile (never makes one on another counselor's lead).
        if ($lead->nikah_profile_id && \App\Support\CustomerService::isCsr(auth()->user())) {
            return;
        }

        abort_unless((int) $lead->assigned_to === (int) auth()->id(), 403, 'This client is assigned to another Nikah Counselor, so it is hidden from your account for privacy. If this client should be yours, ask your admin to reassign it to you.');
    }

    public function show(Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);

        $profile = $lead->nikahProfile;

        if (! $profile) {
            return response()->json([
                'has_profile' => false,
                'prefill' => [
                    'name' => $lead->name,
                    'phone' => $lead->phone,
                    'email' => $lead->email,
                    'gender' => $lead->gender,
                ],
            ]);
        }

        return response()->json(['has_profile' => true, 'profile' => $this->profilePayload($profile)]);
    }

    public function store(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);

        $profile = $lead->nikahProfile;

        if (! $profile) {
            $missing = array_diff(self::CREATION_REQUIRED, array_keys(array_filter($request->all())));
            if (blank($request->input('identifier'))) {
                $missing[] = 'identifier';
            }
            if ($missing) {
                throw ValidationException::withMessages(
                    collect($missing)->mapWithKeys(fn ($f) => [$f => __('db.The :field field is required to create this profile.', ['field' => $this->fieldLabel($f)])])->toArray()
                );
            }

            $identifier = trim((string) $request->input('identifier'));
            $isEmail = str_contains($identifier, '@');
            // Owner, 29 Dec 2026: the client already has a Sallaamti account
            // with the lead's number: link its profile, or make the profile on it.
            $account = \App\Support\WizardExistingAccount::forLead($lead);
            $useAccount = $account && \App\Support\WizardExistingAccount::matches($account, $identifier, $isEmail);
            if ($useAccount && $account->nikahProfile) {
                if ($refusal = \App\Support\WizardExistingAccount::linkProfile($lead, $account->nikahProfile)) {
                    throw ValidationException::withMessages(['identifier' => $refusal]);
                }

                return response()->json([
                    'profile' => $this->profilePayload($account->nikahProfile->fresh()),
                    'credentials' => null,
                    'linked_existing' => true,
                    'message' => \App\Support\WizardExistingAccount::linkedMessage($account->nikahProfile),
                ]);
            }
            if (! $useAccount && ($dupe = \App\Support\WizardExistingAccount::duplicate($identifier, $isEmail))) {
                throw ValidationException::withMessages(['identifier' => __('db.This email or phone number is already registered to another account.') . ' ' . $dupe['message']]);
            }
        }
        if (! $profile && ! ($useAccount ?? false)) {
            $request->validate([
                'identifier' => [$isEmail ? 'email' : 'string', $isEmail ? 'unique:users,email' : 'unique:users,phone'],
            ], [], ['identifier' => $this->fieldLabel('identifier')]);
            // The same number typed another way ("+92 345…" vs "0345…") is
            // the same person: don't make them a second account.
            if (! $isEmail && LoginLookup::phoneTaken($identifier)) {
                throw ValidationException::withMessages(['identifier' => __('db.This email or phone number is already registered to another account.')]);
            }
            if ($refusal = \App\Support\LeadGuard::registrationRefusal($lead, $identifier, $isEmail)) {
                throw ValidationException::withMessages(['identifier' => $refusal]);
            }
        }

        $submittedKeys = array_diff(array_keys($request->all()), self::NC_FORBIDDEN_FIELDS);

        if ($request->has('height') || $request->has('height_other')) {
            $submittedKeys[] = 'height';
            $submittedKeys[] = 'height_other';
        }
        if ($request->has('sect') || $request->has('sect_other')) {
            $submittedKeys[] = 'sect';
            $submittedKeys[] = 'sect_other';
        }
        if ($request->has('languages') || $request->has('language_other')) {
            $submittedKeys[] = 'languages';
            $submittedKeys[] = 'languages.*';
            $submittedKeys[] = 'language_other';
        }

        if ($request->has('education')) {
            $submittedKeys[] = 'education_other';
        }

        $rules = collect($this->nikahProfileRules($profile, $this->sharedWizard()))->only(array_unique($submittedKeys))->toArray();

        if ($request->has('gender')) {
            $rules['gender'] = ['required', 'in:male,female'];
        }

        $validated = $this->normalizeNikahInput($request->validate($rules, $this->nikahProfileMessages()));

        $gender = $validated['gender'] ?? null;
        unset($validated['gender']);

        if ($request->has('height') || $request->has('height_other')) {
            $validated['height'] = $this->resolveHeight($request);
            unset($validated['height_other']);
        }
        if ($request->has('sect') || $request->has('sect_other')) {
            $validated['sect'] = $this->resolveSect($request);
            unset($validated['sect_other']);
        }
        if ($request->has('languages') || $request->has('language_other')) {
            $validated['language'] = $this->resolveLanguage($request);
            unset($validated['languages'], $validated['language_other']);
        }
        if ($request->has('open_to_polygamy')) {
            $validated['open_to_polygamy'] = $request->boolean('open_to_polygamy');
        }

        $credentials = null;

        if (! $profile && ($useAccount ?? false)) {
            // On the client's own account: no new login, its password stays.
            $user = $account;
            $user->update(array_filter(['gender' => $gender ?: $user->gender]));
            $validated['user_id'] = $user->id;
            $validated['public_token'] = Str::random(32);
            $validated['created_by'] = auth()->id();
            $validated['payment_amount'] = NikahProfile::feeForMaritalStatus($validated['marital_status'] ?? null, $gender ?: $user->gender, $validated['city'] ?? null);
            $profile = NikahProfile::create($validated);
            $lead->update(['nikah_profile_id' => $profile->id, 'status' => Lead::statusForLinkedProfile($profile->id)]);
            MatchmakingTimelineEvent::log($lead, $profile, 'registration_started', 'Matchmaker made the Nikah profile on the client\'s existing Sallaamti account.');
        } elseif (! $profile) {
            $identifier = trim((string) $request->input('identifier'));
            $isEmail = str_contains($identifier, '@');
            // Owner, 24 Dec 2026: stored as 03XXXXXXXXX (what the client types
            // at login), not as typed ("0345-589…", "+92 345…").
            $identifier = $isEmail ? strtolower($identifier) : LoginLookup::normalizePhone($identifier);
            // An email login still gets the lead's phone on the account, so
            // the client can log in with the number they know.
            $accountPhone = $isEmail
                ? (($leadPhone = LoginLookup::normalizePhone($lead->phone)) && ! LoginLookup::phoneTaken($leadPhone) ? $leadPhone : null)
                : $identifier;

            // Same real-password-up-front hand-off as the web walk-in
            // wizard (Admin\NikahProfileWizardController::finalize()) —
            // the counselor needs something to copy-paste to the client
            // immediately, not a random unknown password.
            $plainPassword = $this->generateTempPassword();

            $user = $this->createMinimalUser(
                $lead->name,
                $isEmail ? $identifier : null,
                $accountPhone,
                $plainPassword,
                'password',
                true,
            );
            if ($gender) {
                $user->update(['gender' => $gender]);
            }

            $validated['user_id'] = $user->id;
            $validated['public_token'] = Str::random(32);
            $validated['created_by'] = auth()->id();
            $validated['payment_amount'] = NikahProfile::feeForMaritalStatus($validated['marital_status'] ?? null, $gender, $validated['city'] ?? null);
            $profile = NikahProfile::create($validated);

            $lead->update(['nikah_profile_id' => $profile->id, 'status' => Lead::statusForLinkedProfile($profile->id)]);
            MatchmakingTimelineEvent::log($lead, $profile, 'registration_started', 'Matchmaker started assisted registration.');
            MatchmakingTimelineEvent::log($lead, $profile, 'credentials_issued', 'Login credentials generated and shown to the Nikah Counselor for hand-off.');

            $credentials = [
                'identifier' => $identifier,
                'password' => $plainPassword,
                'is_email' => $isEmail,
                'app_url' => setting('mobile_app_android_url', 'https://play.google.com/store/apps/details?id=com.sallaamti.app&pcampaignid=web_share'),
            ];
        } else {
            if (array_key_exists('guardian_contact', $validated)
                && ($refusal = \App\Support\LeadGuard::guardianContactRefusal($lead, $profile, $validated['guardian_contact']))) {
                throw ValidationException::withMessages(['guardian_contact' => $refusal]);
            }
            if ($gender && $profile->user) {
                $profile->user->update(['gender' => $gender]);
            }
            $profile->update($validated);
        }

        return response()->json([
            'profile' => $this->profilePayload($profile->fresh()),
            'credentials' => $credentials,
        ], $profile->wasRecentlyCreated ? 201 : 200);
    }

    public function payment(Request $request, Lead $lead): JsonResponse
    {
        $user = $request->user();
        abort_unless(CustomerService::canCollectFee($user), 403, __('db.The verification fee is collected by customer service, not by Nikah Counselors.'));
        $this->authorizeLead($lead);
        // Anti-fraud (owner, 20 Dec 2026): only for a client admin assigned to
        // you, even if your role can see every lead.
        abort_unless($user->hasRole('admin') || (int) $lead->assigned_to === (int) $user->id, 403, __('db.You can upload a receipt only for a client assigned to you.'));

        $profile = $lead->nikahProfile;
        abort_unless($profile, 422, __('db.This client has no linked Nikah profile yet.'));
        abort_if($profile->payment_status === 'confirmed', 422, __('db.Payment is already confirmed for this profile.'));
        // A receipt already waiting for admin (e.g. the member's own) is never
        // replaced by someone else's upload.
        abort_if(
            $profile->payment_status === 'submitted' && (int) $profile->payment_submitted_by !== (int) $user->id,
            422,
            __('db.A receipt for this client is already waiting for admin review.')
        );

        $fee = $profile->applicableVerificationFee();
        abort_if($fee <= 0, 422, __('db.No verification fee applies to this profile, nothing to submit.'));

        $validated = $request->validate([
            'payment_method' => ['required', 'in:jazzcash,bank_transfer,cash,whatsapp,other'],
            // The transaction ID is how admin matches the receipt to the
            // account statement, so it is required for JazzCash and bank.
            'payment_reference' => ['nullable', 'required_if:payment_method,jazzcash,bank_transfer', 'string', 'max:100'],
            'payment_screenshot' => ['required', 'image', 'max:4096'],
        ], [
            'payment_reference.required_if' => __('db.Enter the transaction ID (TID) from the receipt.'),
        ]);

        $screenshotPath = ImageOptimizer::store($request->file('payment_screenshot'), 'nikah/payments', 'private');

        $this->recordNikahPaymentSubmission($profile, $validated['payment_method'], $validated['payment_reference'] ?? null, $screenshotPath);

        MatchmakingTimelineEvent::log($lead, $profile, 'payment_submitted', 'Payment proof submitted for admin review.');

        return response()->json(['message' => __('db.Payment proof submitted — our team will confirm it shortly.'), 'profile' => $this->profilePayload($profile->fresh())]);
    }

    private function profilePayload(NikahProfile $profile): array
    {
        return app(NikahProfileController::class)->profilePayload($profile, $this->sharedWizard());
    }
}
