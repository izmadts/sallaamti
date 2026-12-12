<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HasWizardSteps;
use App\Http\Controllers\Concerns\ValidatesNikahProfile;
use App\Models\NikahProfile;
use App\Services\ImageOptimizer;
use App\Services\MetaConversionsApi;
use App\Support\CountryStates;
use App\Support\NikahOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class NikahProfileWizardController extends Controller
{
    use HasWizardSteps, ValidatesNikahProfile;

    protected string $wizardKey = 'nikah_profile';

    // The shared wizard order (owner, 12 Dec 2026) — the same steps, in the
    // same order, as the admin wizard and both apps. See NikahOptions::STEPS.
    // Open to polygamy and ethnicity are no longer asked anywhere.
    protected array $wizardStepFields = [
        'basic' => ['date_of_birth', 'height', 'height_other', 'marital_status', 'has_children', 'children_count', 'living_situation', 'city', 'address', 'state', 'country'],
        'deen' => ['sect', 'sect_other', 'prayer_frequency', 'hijab_or_beard', 'smokes', 'diet', 'education', 'education_other', 'profession'],
        'family' => ['guardian_name', 'guardian_contact', 'guardian_relation', 'caste', 'family_type', 'languages', 'languages.*', 'language_other'],
        'about' => ['about', 'expectations', 'pref_min_age', 'pref_max_age', 'pref_city', 'pref_sect', 'pref_education', 'pref_marital_status', 'pref_income', 'pref_other'],
        'verification' => ['cnic_number', 'photo', 'allow_photo_sharing', 'visibility'],
    ];

    private function stepTitles(): array
    {
        return array_map(fn ($t) => __('db.' . $t), NikahOptions::STEPS);
    }

    public function start()
    {
        if (Auth::user()->nikahProfile) {
            return redirect()->route('nikah.show');
        }

        $step = $this->firstIncompleteWizardStep();

        return $step
            ? redirect()->route('nikah.create.step', $step)
            : redirect()->route('nikah.create.review');
    }

    public function showStep(string $step)
    {
        if (Auth::user()->nikahProfile) {
            return redirect()->route('nikah.show');
        }

        abort_unless(array_key_exists($step, $this->wizardStepFields), 404);

        $data = $this->wizardStepData($step);

        // Don't make members retype what they already told us on their main
        // account profile — prefill from there the first time this step is
        // shown, but never clobber anything they've already entered here.
        if ($step === 'basic' && empty($data['city']) && Auth::user()->city) {
            $data['city'] = Auth::user()->city;
        }

        // A son/daughter account: the parent is the guardian by default.
        if ($step === 'family' && Auth::user()->guardian_user_id) {
            foreach (app(\App\Services\FamilyAccounts::class)->guardianDefaults(Auth::user()) as $field => $value) {
                if (empty($data[$field])) {
                    $data[$field] = $value;
                }
            }
        }

        return view("nikah.wizard.step-{$step}", [
            'step' => $step,
            'steps' => $this->wizardSteps(),
            'stepTitles' => $this->stepTitles(),
            'data' => $data,
            'accountGender' => Auth::user()->gender,
            'countries' => $step === 'basic' ? CountryStates::countries() : [],
            'countryStates' => $step === 'basic' ? CountryStates::map() : [],
        ]);
    }

    public function saveStep(Request $request, string $step)
    {
        abort_unless(array_key_exists($step, $this->wizardStepFields), 404);

        if (Auth::user()->nikahProfile) {
            return redirect()->route('nikah.show');
        }

        $rules = collect($this->nikahProfileRules())->only($this->wizardStepFields[$step])->toArray();
        $existing = $this->wizardStepData($step);

        // Gender isn't a NikahProfile column — it lives on the account and
        // is never duplicated — but matching is opposite-gender, so it must
        // be set before a profile can be created. Asked here only when the
        // account doesn't have it yet (owner, 12 Dec 2026: don't ask twice).
        $askGender = $step === 'basic' && !Auth::user()->gender;
        if ($askGender) {
            $rules['gender'] = ['required', 'in:male,female'];
        }

        $validated = $this->normalizeNikahInput($request->validate($rules, $this->nikahProfileMessages()));

        if ($askGender) {
            Auth::user()->update(['gender' => $validated['gender']]);
        }
        unset($validated['gender']);

        if ($step === 'basic') {
            $validated['height'] = $this->resolveHeight($request);
        }

        if ($step === 'family') {
            $validated['language'] = $this->resolveLanguage($request);
        }

        if ($step === 'deen') {
            $validated['sect'] = $this->resolveSect($request);
        }

        if ($step === 'verification') {
            // CNIC front/back upload retired — only the profile photo is
            // stored as a file here now.
            try {
                if ($request->hasFile('photo')) {
                    $validated['photo'] = ImageOptimizer::store($request->file('photo'), 'nikah/photos', 'private', maxDimension: 1200, quality: 82);
                } elseif (!empty($existing['photo'])) {
                    $validated['photo'] = $existing['photo'];
                }
            } catch (\Throwable $e) {
                report($e);
                return back()->withInput()->withErrors(['photo' => 'Sorry, we could not save your uploaded photo — please try again in a moment. If this keeps happening, contact support.']);
            }

            $validated['allow_photo_sharing'] = $request->boolean('allow_photo_sharing');
        }

        $this->saveWizardStep($step, $validated);

        $steps = $this->wizardSteps();
        $nextIndex = array_search($step, $steps) + 1;

        $redirectUrl = $nextIndex < count($steps)
            ? route('nikah.create.step', $steps[$nextIndex])
            : route('nikah.create.review');

        // The verification step submits via fetch() (see step-verification's
        // script) specifically so a browser-level upload failure — e.g.
        // Chrome's ERR_UPLOAD_FILE_CHANGED, thrown when a selected file was
        // touched by something like OneDrive sync between selection and
        // submit — surfaces as a friendly in-page message instead of
        // replacing the whole page with Chrome's own network-error screen.
        // A JSON response is what makes that possible; the plain redirect
        // stays the fallback for non-JS/JS-disabled submissions.
        if ($request->wantsJson()) {
            return response()->json(['redirect' => $redirectUrl]);
        }

        return redirect($redirectUrl);
    }

    public function review()
    {
        if (Auth::user()->nikahProfile) {
            return redirect()->route('nikah.show');
        }

        if ($incomplete = $this->firstIncompleteWizardStep()) {
            return redirect()->route('nikah.create.step', $incomplete);
        }

        return view('nikah.wizard.review', [
            'steps' => $this->wizardSteps(),
            'stepTitles' => $this->stepTitles(),
            'data' => $this->wizardAllData(),
        ]);
    }

    public function finalize()
    {
        if (Auth::user()->nikahProfile) {
            return redirect()->route('nikah.show');
        }

        if ($this->firstIncompleteWizardStep()) {
            return redirect()->route('nikah.create');
        }

        $validated = $this->wizardAllData();
        $validated['user_id'] = Auth::id();
        $validated['payment_amount'] = NikahProfile::feeForMaritalStatus($validated['marital_status'] ?? null, Auth::user()->gender, $validated['city'] ?? null);
        $validated['public_token'] = Str::random(32);
        $validated['registration_conversion_sent_at'] = now();

        NikahProfile::create($validated);

        // Keep the two profiles in sync both ways — if the account-level
        // city was never set, this is real data the member just typed, so
        // carry it over instead of leaving it blank.
        if (!Auth::user()->city && !empty($validated['city'])) {
            Auth::user()->update(['city' => $validated['city']]);
        }

        $this->clearWizardSession();
        session()->flash('conversion_event', 'nikah_profile_created');

        // Shared with the browser Pixel via the dataLayer push (see
        // partials/gtm-body.blade.php) so Meta can dedupe this CAPI call
        // against whatever Pixel tag fires from the same page load, instead
        // of double-counting one CompleteRegistration.
        $eventId = app(MetaConversionsApi::class)->send('CompleteRegistration', Auth::user(), ['content_name' => 'nikah_profile'], request());
        MetaConversionsApi::rememberAttribution(Auth::user()->nikahProfile()->first(), request(), 'web');
        session()->flash('conversion_event_data', ['meta_event_id' => $eventId]);

        return redirect()->route('nikah.payment')->with('status', 'Profile submitted! Please complete the verification fee payment to proceed.');
    }
}
