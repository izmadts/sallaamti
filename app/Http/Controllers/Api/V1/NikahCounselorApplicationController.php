<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Auth\Concerns\RegistersMinimalUsers;
use App\Http\Controllers\Controller;
use App\Models\MatchmakerApplication;
use App\Services\ImageOptimizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

// Guest-accessible mobile counterpart to the web NikahCounselorApplicationController
// — same validation, same MatchmakerApplication::create() call, same
// account-creation-at-apply-time behavior (see the web controller's class
// docblock). No honeypot field here since a mobile app has no bot-fillable
// HTML form to protect; throttled instead.
class NikahCounselorApplicationController extends Controller
{
    use RegistersMinimalUsers;

    // Found live (16 Nov 2026): on a slow mobile connection, submitting the
    // whole application in one multipart request (text fields + selfie
    // together) meant the selfie upload alone could blow the request
    // timeout and the applicant lost everything they'd typed, not just the
    // photo. The NC app now calls this the moment a selfie is picked —
    // while the applicant is still filling in the rest of the form, not
    // racing a timeout — and store() below accepts the returned path
    // instead of the raw file.
    public function uploadSelfie(Request $request): JsonResponse
    {
        $request->validate([
            'selfie_photo' => ['required', 'image', 'max:4096'],
        ]);

        $path = ImageOptimizer::store($request->file('selfie_photo'), 'matchmaker-applications/selfies', 'private');

        return response()->json(['path' => $path], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'guardian_name' => ['required', 'string', 'max:255'],
            'mobile_number' => ['required', 'string', 'max:30', 'unique:matchmaker_applications,mobile_number'],
            // See the web controller's matching comment — required so
            // certify() can match an existing Sallaamti account by email
            // instead of blindly creating a duplicate one.
            'email' => ['required', 'email', 'max:255'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'gender' => ['required', 'in:male,female'],
            'age' => ['required', 'integer', 'min:21', 'max:70'],
            'marital_status' => ['required', 'in:never_married,divorced,widowed,married,separated'],
            'qualification' => ['required', 'in:' . implode(',', array_keys(MatchmakerApplication::QUALIFICATIONS))],
            'qualification_other' => ['required_if:qualification,other', 'nullable', 'string', 'max:100'],
            // Either a raw file (web form, or an older app build) or the
            // path uploadSelfie() already returned (current app build) —
            // never both required at once.
            'selfie_photo' => ['required_without:selfie_photo_path', 'nullable', 'image', 'max:4096'],
            'selfie_photo_path' => ['required_without:selfie_photo', 'nullable', 'string'],
            // CNIC number is optional, on the form and here; CNIC front/
            // back photo upload is retired here too, same policy change as
            // the member Nikah profile.
            'cnic_number' => ['nullable', 'string', 'max:20', 'unique:matchmaker_applications,cnic_number'],
            'area' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            // Mandatory, not "add it later" — see the web controller's
            // matching comment.
            'payout_method' => ['required', 'in:bank_transfer,jazzcash,easypaisa'],
            'payout_account_title' => ['required', 'string', 'max:255'],
            'payout_account_number' => ['required', 'string', 'max:50'],
            'payout_bank_name' => ['required_if:payout_method,bank_transfer', 'nullable', 'string', 'max:100'],
            'consent_accepted' => ['accepted'],
            'terms_accepted' => ['accepted'],
            // See the web controller's matching comment.
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        // Before the selfie is stored, so a phone/password mismatch leaves no file behind.
        $existingUser = $this->existingApplicantAccount($validated['email'], $validated['mobile_number'], $validated['password']);

        if ($request->hasFile('selfie_photo')) {
            $validated['selfie_photo'] = ImageOptimizer::store($request->file('selfie_photo'), 'matchmaker-applications/selfies', 'private');
        } else {
            // Trust it only after confirming it's really a file uploadSelfie()
            // itself stored (not an arbitrary client-supplied path) and that
            // it's still actually there.
            $path = $validated['selfie_photo_path'];
            abort_unless(
                str_starts_with($path, 'matchmaker-applications/selfies/') && \Illuminate\Support\Facades\Storage::disk('private')->exists($path),
                422,
                'That selfie upload has expired or is missing — please retake it.'
            );
            $validated['selfie_photo'] = $path;
        }
        unset($validated['selfie_photo_path']);

        // This endpoint is guest-only (no auth:sanctum), unlike the web
        // controller — so there's no "already signed in" case to check here.
        $validated['user_id'] = $existingUser
            ? $existingUser->id
            : $this->createMinimalUser($validated['full_name'], $validated['email'], $validated['mobile_number'], $validated['password'])->id;
        $validated['consent_accepted'] = true;
        $validated['terms_accepted'] = true;
        unset($validated['password']);
        $validated['ip_address'] = $request->ip();
        $validated['user_agent'] = $request->userAgent();
        $validated['device_city'] = $this->lookupCity($request->ip());

        MatchmakerApplication::create($validated);

        return response()->json([
            'message' => __('db.Thank you! Your application has been received — our team will review it and be in touch soon.'),
        ], 201);
    }

    private function lookupCity(?string $ip): ?string
    {
        if (!$ip || in_array($ip, ['127.0.0.1', '::1'])) {
            return null;
        }

        try {
            $response = Http::timeout(2)->get("http://ip-api.com/json/{$ip}", ['fields' => 'status,city,regionName']);

            if ($response->ok() && $response->json('status') === 'success') {
                return trim(($response->json('city') ?: '') . ', ' . ($response->json('regionName') ?: ''), ', ');
            }
        } catch (\Throwable $e) {
            // Best-effort — never blocks the actual application.
        }

        return null;
    }
}
