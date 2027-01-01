<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ValidatesNikahProfile;
use App\Http\Controllers\Controller;
use App\Models\NikahProfile;
use App\Services\ImageOptimizer;
use App\Services\MetaConversionsApi;
use App\Support\NikahOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// The app's Nikah profile wizard sends one screen's fields per call rather
// than the whole 30-field form at once — store() validates and saves just
// whatever's present (same partial-save shape as the web wizard's
// per-step saveStep(), but upserting the real row instead of PHP session
// state, since a token-authenticated mobile client has no server session
// to persist step state in between screens).
class NikahProfileController extends Controller
{
    use ValidatesNikahProfile;

    // The DB columns with no ->nullable()/->default() — a row literally
    // cannot be INSERTed without these, so the app's first wizard screen
    // must collect all four together before the very first store() call.
    // Guardian name/contact were in this list until the shared wizard moved
    // the guardian to step 3 (12 Dec 2026); those columns are nullable now.
    private const CREATION_REQUIRED = ['date_of_birth', 'city'];

    // Builds from here show the shared wizard (Khula, required partner
    // preferences and guardian relation, no polygamy/ethnicity) and get its
    // stricter rules. Older builds keep the old ones so nobody gets stuck.
    public const SHARED_WIZARD_FROM_BUILD = 67;

    // Human labels for field-name-interpolated messages below — translated
    // via __('db.') same as the message templates themselves, so e.g. a
    // Urdu speaker sees "شہر" rather than the raw column name "city".
    // Casing matters: the `translations` table's lookup is case-insensitive
    // on write (MySQL's default collation), so e.g. seeding a lowercase
    // 'age' silently updated a pre-existing 'Age' row from the website's
    // own forms rather than creating a separate one — these values must
    // match that existing casing exactly, or the __('db.') lookup (which
    // *is* case-sensitive, a plain PHP array key match) misses it.
    private const FIELD_LABELS = [
        'date_of_birth' => 'Date of Birth',
        'city' => 'City',
        'guardian_name' => 'Guardian Name',
        'guardian_contact' => 'Guardian Contact Number',
    ];

    private function fieldLabel(string $field): string
    {
        return __('db.'.(self::FIELD_LABELS[$field] ?? $field));
    }

    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->nikahProfile;

        if (! $profile) {
            return response()->json(['has_profile' => false]);
        }

        // Same lazy waiver the web NikahPaymentController::show() applies —
        // see that method for why this isn't a bulk migration.
        if ($profile->payment_status !== 'confirmed' && $profile->applicableVerificationFee() <= 0) {
            $profile->update([
                'payment_status' => 'confirmed',
                'payment_amount' => 0,
                'payment_method' => 'waived',
                'payment_confirmed_at' => now(),
                'payment_rejection_reason' => null,
                'fee_waived' => true,
                'fee_waived_reason' => ! setting('nikah_payment_required', true) ? 'Payment disabled site-wide' : 'Marital status discount (100%)',
            ]);
        }

        $body = ['has_profile' => true, 'profile' => $this->profilePayload($profile)];

        // Owner, 1 Jan 2027: build 81+ reminds the member (every 3 days) to
        // fill the partner requirements that aren't set yet.
        if (\App\Support\NikahRequirements::newBuild($request)) {
            $missing = \App\Support\NikahRequirements::missing($profile);
            $body['requirements_missing'] = $missing !== [];
            $body['requirements_missing_fields'] = $missing;
            $body['requirements_missing_labels'] = \App\Support\NikahRequirements::labels($missing);
        }

        return response()->json($body);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->nikahProfile;

        if (! $profile) {
            $missing = array_diff(self::CREATION_REQUIRED, array_keys(array_filter($request->all())));
            if ($missing) {
                throw ValidationException::withMessages(
                    collect($missing)->mapWithKeys(fn ($f) => [$f => __('db.The :field field is required to create your profile.', ['field' => $this->fieldLabel($f)])])->toArray()
                );
            }
        }

        $submittedKeys = array_keys($request->all());

        // "Other" pairs (height/sect) and the multi-select language list
        // resolve down to a single stored column — pull in the rule for
        // whichever half of the pair the client actually sent.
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

        $strict = (int) $request->header('X-App-Build', 0) >= self::SHARED_WIZARD_FROM_BUILD;
        $rules = collect($this->nikahProfileRules($profile, $strict, \App\Support\NikahRequirements::newBuild($request)))->only(array_unique($submittedKeys))->toArray();

        if ($request->has('gender')) {
            $rules['gender'] = ['required', 'in:male,female'];
        }

        $validated = $this->normalizeNikahInput($request->validate($rules, $this->nikahProfileMessages()));

        if (array_key_exists('gender', $validated)) {
            if ($validated['gender'] !== $user->gender) {
                $user->update(['gender' => $validated['gender']]);
            }
            unset($validated['gender']);
        }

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
        if ($request->has('allow_photo_sharing')) {
            $validated['allow_photo_sharing'] = $request->boolean('allow_photo_sharing');
        }

        // CNIC front/back upload retired — only the profile photo is stored
        // as a file here now.
        try {
            if ($request->hasFile('photo')) {
                $validated['photo'] = ImageOptimizer::store($request->file('photo'), 'nikah/photos', 'private', maxDimension: 1200, quality: 82);
            }
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['photo' => __('db.Sorry, we could not save your uploaded photo — please try again in a moment.')]);
        }

        if (! $profile) {
            $validated['user_id'] = $user->id;
            $validated['public_token'] = Str::random(32);
            $validated['payment_amount'] = NikahProfile::feeForMaritalStatus($validated['marital_status'] ?? null, $user->gender, $validated['city'] ?? null);
            $profile = NikahProfile::create($validated);

            if ($profile->startsPaymentDeadline()) {
                $profile->update(['payment_deadline_at' => now()->addDays(7)]);
            }

            if (! $user->city && ! empty($validated['city'])) {
                $user->update(['city' => $validated['city']]);
            }
        } else {
            $profile->update($validated);
        }

        return response()->json(['profile' => $this->profilePayload($profile->fresh())], $profile->wasRecentlyCreated ? 201 : 200);
    }

    // A completeness gate the app calls before moving on to the payment
    // step — doesn't write anything itself, since every field is already
    // persisted incrementally by store() above. Used to also require
    // cnic_number/cnic_front_image/cnic_back_image; CNIC photos are retired
    // and CNIC number is now optional (payment confirmation is the
    // verification signal — see ValidatesNikahProfile), so there's nothing
    // left for this gate to check beyond a profile existing at all.
    public function submit(Request $request): JsonResponse
    {
        $profile = $request->user()->nikahProfile;

        if (! $profile) {
            throw ValidationException::withMessages(['profile' => __('db.Create your profile first.')]);
        }

        // Unlike the web wizard's finalize() (one-shot, guarded by
        // Auth::user()->nikahProfile before it ever runs), this screen can
        // be re-reached and re-submitted any number of times — the
        // timestamp guard keeps a repeat tap from sending a duplicate
        // CompleteRegistration for the same profile.
        if (! $profile->registration_conversion_sent_at) {
            $profile->update(['registration_conversion_sent_at' => now()]);
            app(MetaConversionsApi::class)->send('CompleteRegistration', $request->user(), ['content_name' => 'nikah_profile'], $request);
        }
        MetaConversionsApi::rememberAttribution($profile, $request, 'app');

        return response()->json([
            'message' => __('db.Profile submitted for verification.'),
            'profile' => $this->profilePayload($profile),
        ]);
    }

    // Self-service, no admin approval, capped at NikahProfile::
    // MAX_PAYMENT_DEADLINE_EXTENSIONS — see that model's own comments and
    // the web equivalent, NikahSafetyController::extendPaymentDeadline().
    // A dedicated JSON-returning method rather than reusing that web
    // controller directly — it responds with back(), which has no
    // meaningful target for a token-authenticated app request.
    public function extendPaymentDeadline(Request $request): JsonResponse
    {
        $profile = $request->user()->nikahProfile;
        abort_unless($profile, 404);
        abort_if($profile->isSuspended(), 403, __('db.Your profile has been suspended by our moderation team. Please contact support.'));
        abort_unless($profile->payment_deadline_at, 422, __('db.This profile was never on a payment deadline.'));

        if (! $profile->canExtendPaymentDeadline()) {
            throw ValidationException::withMessages([
                'extend' => __('db.You\'ve used all :count self-service extensions. Please contact us on WhatsApp to reactivate your profile.', ['count' => NikahProfile::MAX_PAYMENT_DEADLINE_EXTENSIONS]),
            ]);
        }

        $profile->extendPaymentDeadline();

        return response()->json(['profile' => $this->profilePayload($profile->fresh())]);
    }

    /**
     * @param  bool|null  $sharedWizard  Whether the calling app shows the shared
     *                                   wizard; null reads it from this request's X-App-Build. Older
     *                                   builds' dropdowns break on a value they don't list, so they get
     *                                   Khula as Divorced and a single preferred marital status.
     */
    public function profilePayload(NikahProfile $profile, ?bool $sharedWizard = null): array
    {
        $sharedWizard ??= (int) request()->header('X-App-Build', 0) >= self::SHARED_WIZARD_FROM_BUILD;
        $prefMarital = NikahOptions::prefList($profile->pref_marital_status);

        return [
            ...($sharedWizard ? [] : [
                'marital_status' => $profile->marital_status === 'khula' ? 'divorced' : $profile->marital_status,
                'pref_marital_status' => count($prefMarital) === 1 ? str_replace('khula', 'divorced', $prefMarital[0]) : null,
            ]),
            ...($sharedWizard ? [
                'height_label' => NikahOptions::heightLabel($profile->height),
                'pref_sect_list' => NikahOptions::prefList($profile->pref_sect),
                'pref_marital_status_list' => $prefMarital,
                // "Any" was chosen explicitly (as opposed to never answered).
                'pref_sect_any' => $profile->pref_sect === NikahOptions::ANY,
                'pref_marital_status_any' => $profile->pref_marital_status === NikahOptions::ANY,
            ] : []),
        ] + [
            'id' => $profile->id,
            'public_token' => $profile->public_token,
            'gender' => $profile->user?->gender,
            'date_of_birth' => $profile->date_of_birth?->toDateString(),
            'age' => $profile->age,
            'height' => $profile->height,
            'marital_status' => $profile->marital_status,
            'has_children' => $profile->has_children,
            'children_count' => $profile->children_count,
            'living_situation' => $profile->living_situation,
            'open_to_polygamy' => $profile->open_to_polygamy,
            'sect' => $profile->sect,
            'caste' => $profile->caste,
            'prayer_frequency' => $profile->prayer_frequency,
            'hijab_or_beard' => $profile->hijab_or_beard,
            'smokes' => $profile->smokes,
            'diet' => $profile->diet,
            'education' => $profile->education,
            'profession' => $profile->profession,
            'city' => $profile->city,
            'address' => $profile->address,
            'state' => $profile->state,
            'country' => $profile->country,
            'ethnicity' => $profile->ethnicity,
            'language' => $profile->language,
            'family_type' => $profile->family_type,
            'guardian_name' => $profile->guardian_name,
            'guardian_contact' => $profile->guardian_contact,
            'guardian_relation' => $profile->guardian_relation,
            'about' => $profile->about,
            'expectations' => $profile->expectations,
            'has_photo' => (bool) $profile->photo,
            'allow_photo_sharing' => $profile->allow_photo_sharing,
            'has_cnic_number' => (bool) $profile->cnic_number,
            'verification_status' => $profile->verification_status,
            'rejection_reason' => $profile->rejection_reason,
            'visibility' => $profile->visibility,
            'is_active' => $profile->is_active,
            'payment_status' => $profile->payment_status,
            // Shown on the app's payment screen when admin rejected the proof,
            // so the member knows what to fix before paying again.
            'payment_rejection_reason' => $profile->payment_status === 'rejected' ? $profile->payment_rejection_reason : null,
            // The app logs Meta's Purchase once the fee is confirmed (same
            // event_id as the server event: nikah_fee_<id>).
            'payment_confirmed_at' => $profile->payment_status === 'confirmed' ? $profile->payment_confirmed_at?->toIso8601String() : null,
            'fee_waived' => $profile->fee_waived,
            'payment_deadline_at' => $profile->payment_deadline_at?->toIso8601String(),
            'payment_deadline_days_remaining' => $profile->paymentDeadlineDaysRemaining(),
            'is_paused_for_non_payment' => $profile->isPausedForNonPayment(),
            'can_extend_payment_deadline' => $profile->canExtendPaymentDeadline(),
            'payment_deadline_extensions_used' => $profile->payment_deadline_extensions_used,
            'max_payment_deadline_extensions' => NikahProfile::MAX_PAYMENT_DEADLINE_EXTENSIONS,
            'support_whatsapp_link' => whatsapp_link('Hi, my Nikah profile was paused and I\'ve used all my self-service extensions — can you help reactivate it?'),
            'payment_amount' => $profile->payment_status === 'confirmed'
                ? $profile->payment_amount
                : $profile->applicableVerificationFee(),
            'payment_instructions' => [
                'jazzcash_number' => setting('jazzcash_number'),
                'jazzcash_account_title' => setting('jazzcash_account_title'),
                'bank_name' => setting('bank_name'),
                'bank_account_title' => setting('bank_account_title'),
                'bank_account_number' => setting('bank_account_number'),
                'bank_account_iban' => setting('bank_account_iban'),
            ],
            'pref_min_age' => $profile->pref_min_age,
            'pref_max_age' => $profile->pref_max_age,
            'pref_city' => $profile->pref_city,
            'pref_sect' => $profile->pref_sect,
            'pref_education' => $profile->pref_education,
            'pref_marital_status' => $profile->pref_marital_status,
            'pref_income' => $profile->pref_income,
            'pref_other' => $profile->pref_other,
            'completeness_percentage' => $profile->completenessPercentage(),
            'can_browse' => $profile->payment_status === 'confirmed' && $profile->verification_status === 'verified',
            // "Share my profile" (14 Dec 2026): text plus the member's own
            // personal link, like the web's Share My Profile box, and only
            // when that box shows (verified, active, not suspended).
            'share_text' => $profile->verification_status === 'verified' && $profile->is_active && ! $profile->isSuspended() && $profile->public_token
                ? $profile->shareSummary()
                : null,
        ];
    }
}
