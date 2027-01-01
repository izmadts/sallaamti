<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadClientMessage;
use App\Models\LeadMessageReport;
use App\Models\MatchmakerApplication;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahPackage;
use App\Models\User;
use App\Notifications\LeadClientMessageReceived;
use App\Notifications\MatchmakerClientHired;
use App\Notifications\NewLeadMessageReportFiled;
use App\Notifications\NewPackagePaymentSubmitted;
use App\Services\ImageOptimizer;
use App\Support\CounselorSwitch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// The bridge from self-service (a member with their own NikahProfile) into
// the counselor-assisted flow (a Lead, packages, proposals) — entirely
// optional, started by the member from within the app, never forced. Once
// hired, the resulting Lead is a normal client in the counselor's existing
// CRM (matchmaker/clients/*) — nothing counselor-side changes except
// messaging, which needs its own channel (see messages() below).
class NikahHireCounselorController extends Controller
{
    private function myProfile(Request $request)
    {
        $profile = $request->user()->nikahProfile;
        abort_unless($profile, 409, __('db.Create your Nikah profile first.'));

        return $profile;
    }

    public function counselors(Request $request): JsonResponse
    {
        $city = trim((string) $request->query('city', ''));
        $gender = $request->query('gender');

        $rows = MatchmakerApplication::where('status', 'certified')
            ->with('user')
            ->get()
            ->filter(fn (MatchmakerApplication $app) => $app->user && $app->user->hasRole('matchmaker'))
            ->map(fn (MatchmakerApplication $app) => ['user' => $app->user, 'tier' => $app->level]);

        // Customer service staff (CSR, owner 20 Dec 2026) are listed too, with
        // a "Customer Service" tag, without needing a counselor application.
        $csrs = rescue(fn () => User::role('matchmaker')->permission('verification-fee.manage')->get(), collect(), false);
        $csrIds = $csrs->pluck('id')->all();
        $known = $rows->pluck('user.id')->all();
        foreach ($csrs as $csr) {
            if (! in_array($csr->id, $known, true)) {
                $rows->push(['user' => $csr, 'tier' => null]);
            }
        }

        $rows = $rows
            ->when($city !== '', fn ($all) => $all->filter(
                fn ($row) => $row['user']->city && str_contains(strtolower($row['user']->city), strtolower($city))
            ))
            ->when(in_array($gender, ['male', 'female'], true), fn ($all) => $all->filter(
                fn ($row) => $row['user']->gender === $gender
            ))
            // Customer service first: they answer the quickest.
            ->sortByDesc(fn ($row) => in_array($row['user']->id, $csrIds, true));

        return response()->json([
            'counselors' => $rows->map(fn ($row) => [
                'id' => $row['user']->id,
                'name' => $row['user']->name,
                'avatar' => $row['user']->apiAvatarUrl(),
                'bio' => $row['user']->counselor_bio,
                'tier' => $row['tier'],
                'city' => $row['user']->city,
                'gender' => $row['user']->gender,
                'is_customer_service' => in_array($row['user']->id, $csrIds, true),
            ])->values(),
        ]);
    }

    // Creates the Lead the first time a member hires a counselor (skipping
    // straight past the "registration" stage — they're already a full
    // member with a verified-or-verifying NikahProfile), or just
    // reassigns it if one already exists (e.g. they're switching
    // counselors, or had one from an earlier, unrelated contact).
    public function hire(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'counselor_id' => ['required', 'exists:users,id'],
        ]);

        $counselor = User::findOrFail($validated['counselor_id']);
        abort_unless($counselor->hasRole('matchmaker'), 422, 'That account is not a Nikah Counselor.');

        $profile = $this->myProfile($request);
        $user = $request->user();

        // The office's lead with this phone counts too (no second lead), and
        // a lead the office gave a counselor moves only with the admin's OK.
        $lead = CounselorSwitch::leadFor($profile);
        // One lead per person (29 Dec 2026): a lead with the member's email
        // (or number) that has no profile yet is theirs.
        if (! $lead && ($dupe = \App\Support\LeadDuplicates::find($user->phone, $user->email)) && ! $dupe->nikah_profile_id) {
            $dupe->update(['nikah_profile_id' => $profile->id]);
            $lead = $dupe;
        }

        if ($lead && ! CounselorSwitch::memberMayChange($lead, $counselor->id)) {
            CounselorSwitch::requestAndStop($lead, $user, $counselor);
        }

        if ($lead) {
            $lead->update(['assigned_to' => $counselor->id]);
        } else {
            $lead = Lead::create([
                'name' => $user->name,
                'gender' => $user->gender,
                'phone' => $user->phone,
                'email' => $user->email,
                'looking_for' => 'self',
                'source' => 'other',
                'assigned_to' => $counselor->id,
                'nikah_profile_id' => $profile->id,
                'created_by' => $user->id,
            ]);
        }

        MatchmakingTimelineEvent::log($lead, $profile, 'counselor_hired', "{$user->name} chose {$counselor->name} as their Nikah Counselor from the app.");

        try {
            $counselor->notify(new MatchmakerClientHired($lead));
        } catch (\Throwable $e) {
            \Log::error('MatchmakerClientHired notification failed: '.$e->getMessage());
        }

        return response()->json(['lead' => $this->leadPayload($lead)], 201);
    }

    public function myLead(Request $request): JsonResponse
    {
        $profile = $this->myProfile($request);
        $user = $request->user();
        // The office lead with the member's phone counts too (25 Dec 2026).
        $lead = CounselorSwitch::leadFor($profile);
        // One lead per person (29 Dec 2026): a lead with the member's email
        // (or number) that has no profile yet is theirs.
        if (! $lead && ($dupe = \App\Support\LeadDuplicates::find($user->phone, $user->email)) && ! $dupe->nikah_profile_id) {
            $dupe->update(['nikah_profile_id' => $profile->id]);
            $lead = $dupe;
        }
        $lead = $lead && $lead->assigned_to ? $lead : null;

        return response()->json(['lead' => $lead ? $this->leadPayload($lead) : null]);
    }

    // Lets a member undo hire() themselves and fall back to self-service —
    // only while there's no payment in flight for this counselor. Once a
    // package payment is submitted or confirmed, releasing here would strand
    // that transaction (admin's confirm flow attributes commission off
    // assigned_to) or silently abandon money already sent, so that has to
    // go through admin/support instead.
    public function release(Request $request): JsonResponse
    {
        $profile = $this->myProfile($request);
        $lead = CounselorSwitch::assignedLeadFor($profile);
        abort_unless($lead, 409, 'You have not hired a Nikah Counselor.');
        abort_if(
            in_array($lead->package_payment_status, ['submitted', 'confirmed'], true),
            422,
            'You have a package payment in progress with this counselor — contact support to change counselors.'
        );

        if (! CounselorSwitch::memberMayChange($lead, null)) {
            CounselorSwitch::requestAndStop($lead, $request->user(), null);
        }

        $counselorName = $lead->assignedTo?->name ?? 'your counselor';
        $lead->update(['assigned_to' => null]);

        MatchmakingTimelineEvent::log($lead, $profile, 'counselor_released', "{$request->user()->name} went back to self-service instead of {$counselorName}.");

        return response()->json(['message' => __('db.You\'re back to self-service.')]);
    }

    private function leadPayload(Lead $lead): array
    {
        $lead->loadMissing('assignedTo');

        return [
            'id' => $lead->id,
            'counselor' => $lead->assignedTo ? [
                'id' => $lead->assignedTo->id,
                'name' => $lead->assignedTo->name,
                'avatar' => $lead->assignedTo->apiAvatarUrl(),
            ] : null,
            'nikah_package_id' => $lead->nikah_package_id,
            'package_payment_status' => $lead->package_payment_status,
            'package_payment_rejection_reason' => $lead->package_payment_rejection_reason,
            // Dec 2026, extra key: a counselor change waiting for the admin, else null.
            'counselor_change_request' => CounselorSwitch::pendingFor($lead)?->load('toCounselor')->apiPayload(),
            // The is_read column was already written on every send
            // (messages()/sendMessage()) but never surfaced anywhere —
            // this is the first consumer, for an unread badge on the
            // counselor card.
            'unread_message_count' => $lead->clientMessages()->where('sender_id', '!=', auth()->id())->where('is_read', false)->count(),
        ];
    }

    public function packages(Request $request): JsonResponse
    {
        // Older app builds open this screen right after a counselor is
        // hired. Until the member's verification fee is confirmed there
        // are no packages to show (owner, 1 Jan 2027: the Rs 5,000 /
        // 12,000 prices scared clients away while the counselor was asking
        // for the verification fee).
        $verified = $request->user()?->nikahProfile()->value('payment_status') === 'confirmed';

        return response()->json([
            'packages' => ! $verified ? [] : NikahPackage::active()->ordered()->get()->reject->isOneTime()->values()->map(fn (NikahPackage $p) => [
                'id' => $p->id,
                'name' => $p->localizedName(),
                'tagline' => $p->localizedTagline(),
                'description' => $p->localizedDescription(),
                'features' => $p->localizedFeatures(),
                'price' => $p->price,
                'currency' => $p->currency,
                'duration_days' => $p->duration_days,
                'proposal_limit' => $p->proposal_limit,
            ]),
            'payment_instructions' => [
                'jazzcash_number' => setting('jazzcash_number'),
                'jazzcash_account_title' => setting('jazzcash_account_title'),
                'easypaisa_number' => setting('easypaisa_number'),
                'bank_name' => setting('bank_name'),
                'bank_account_title' => setting('bank_account_title'),
                'bank_account_number' => setting('bank_account_number'),
                'bank_account_iban' => setting('bank_account_iban'),
            ],
        ]);
    }

    // Mirrors Public\MatchmakingProgressController::selectPackage() exactly
    // (same fields, same "submitted, awaiting admin review" flow) —
    // Sanctum-authenticated instead of signed-link + last-7-digits, since
    // the member is already signed into the app.
    public function submitPackage(Request $request): JsonResponse
    {
        $profile = $this->myProfile($request);
        $lead = CounselorSwitch::assignedLeadFor($profile);
        abort_unless($lead, 409, 'Hire a Nikah Counselor first.');
        abort_if($lead->package_payment_status === 'submitted', 422, 'A package payment is already awaiting review.');

        $validated = $request->validate([
            'nikah_package_id' => ['required', 'exists:nikah_packages,id'],
            'payment_method' => ['required', 'in:jazzcash,bank_transfer,easypaisa'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_screenshot' => ['required', 'image', 'max:4096'],
        ]);

        $package = NikahPackage::active()->findOrFail($validated['nikah_package_id']);
        abort_if($package->isOneTime(), 422, 'That package is not a Nikah counseling package.');

        $screenshotPath = ImageOptimizer::store($request->file('payment_screenshot'), 'nikah/payments', 'private');

        $lead->update([
            'pending_package_id' => $package->id,
            'package_payment_method' => $validated['payment_method'],
            'package_payment_reference' => $validated['payment_reference'] ?? null,
            'package_payment_screenshot' => $screenshotPath,
            'package_payment_status' => 'submitted',
            'package_payment_rejection_reason' => null,
        ]);

        MatchmakingTimelineEvent::log($lead, $profile, 'package_payment_submitted', "Client selected the {$package->name} package and submitted payment proof.");

        User::role('admin')->each(function ($admin) use ($lead) {
            try {
                $admin->notify(new NewPackagePaymentSubmitted($lead));
            } catch (\Throwable $e) {
                \Log::error('NewPackagePaymentSubmitted notification failed: '.$e->getMessage());
            }
        });

        return response()->json(['lead' => $this->leadPayload($lead->fresh())]);
    }

    private function authorizeLeadParty(Request $request, Lead $lead): void
    {
        $userId = $request->user()->id;
        $isClient = $lead->nikahProfile && (int) $lead->nikahProfile->user_id === (int) $userId;
        $isCounselor = (int) $lead->assigned_to === (int) $userId;

        abort_unless($isClient || $isCounselor, 403);
    }

    public function messages(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLeadParty($request, $lead);

        $messages = $lead->clientMessages()->with('sender')->get();

        $lead->clientMessages()
            ->where('sender_id', '!=', $request->user()->id)
            ->update(['is_read' => true]);

        return response()->json([
            'messages' => $messages->map(fn (LeadClientMessage $m) => [
                'id' => $m->id,
                'message' => $m->message,
                'is_mine' => (int) $m->sender_id === (int) $request->user()->id,
                'sender_name' => $m->sender?->name,
                'created_at' => $m->created_at->toIso8601String(),
                'is_read' => (bool) $m->is_read,
            ]),
        ]);
    }

    public function sendMessage(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLeadParty($request, $lead);

        $request->validate(['message' => ['required', 'string', 'max:1000']]);

        $message = LeadClientMessage::create([
            'lead_id' => $lead->id,
            'sender_id' => $request->user()->id,
            'message' => $request->message,
        ]);

        $recipientId = (int) $lead->assigned_to === (int) $request->user()->id
            ? $lead->nikahProfile?->user_id
            : $lead->assigned_to;
        $recipient = $recipientId ? User::find($recipientId) : null;

        if ($recipient) {
            try {
                $recipient->notify(new LeadClientMessageReceived($message));
            } catch (\Throwable $e) {
                \Log::error('LeadClientMessageReceived notification failed: '.$e->getMessage());
            }
        }

        return response()->json([
            'message' => [
                'id' => $message->id,
                'message' => $message->message,
                'is_mine' => true,
                'sender_name' => $request->user()->name,
                'created_at' => $message->created_at->toIso8601String(),
                'is_read' => false,
            ],
        ], 201);
    }

    // Report a message/conversation on the NC<->client channel — admin-
    // visible only, no automated consequence (see LeadMessageReport's own
    // class comment for why this is a sibling table, not a NikahReport
    // column).
    public function report(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLeadParty($request, $lead);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:1000'],
            'lead_client_message_id' => ['nullable', 'integer', 'exists:lead_client_messages,id'],
        ]);

        $reportedId = (int) $lead->assigned_to === (int) $request->user()->id
            ? $lead->nikahProfile?->user_id
            : $lead->assigned_to;
        abort_unless($reportedId, 422, 'No other party on this conversation to report yet.');

        $messageId = null;
        if ($request->filled('lead_client_message_id')) {
            $message = LeadClientMessage::find($validated['lead_client_message_id']);
            if ($message && (int) $message->lead_id === (int) $lead->id) {
                $messageId = $message->id;
            }
        }

        $report = LeadMessageReport::create([
            'lead_id' => $lead->id,
            'reporter_user_id' => $request->user()->id,
            'reported_user_id' => $reportedId,
            'lead_client_message_id' => $messageId,
            'reason' => $validated['reason'],
            'details' => $validated['details'] ?? null,
        ]);

        User::role('admin')->each(function ($admin) use ($report) {
            try {
                $admin->notify(new NewLeadMessageReportFiled($report));
            } catch (\Throwable $e) {
                \Log::error('NewLeadMessageReportFiled notification failed: '.$e->getMessage());
            }
        });

        return response()->json(['message' => __('db.Report submitted. Our team will review it shortly.')], 201);
    }
}
