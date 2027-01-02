<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\Concerns\RegistersMinimalUsers;
use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\CommissionLedgerEntry;
use App\Models\Lead;
use App\Models\MatchmakerApplication;
use App\Models\User;
use App\Notifications\NikahCounselorCertified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MatchmakerApplicationController extends Controller
{
    use RegistersMinimalUsers;

    public function index(Request $request)
    {
        // Owner, 2 Jan 2027: the team's performance like Google Search
        // Console on top (a period, every number against the period before,
        // NcTeamStats), a leaderboard of working counselors with their payout
        // account, and the application pipeline with stage chips and search.
        $range = \App\Support\NcStats::range($request->query('range', 'last_7'), $request->query('from'), $request->query('to'));

        // Eager-loaded so the list can flag a deactivated certified counselor
        // (user->is_active) without an N+1 per row.
        $query = MatchmakerApplication::with('user')->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Separate from the pipeline `status`: a certified counselor asking
        // for their physical card is a fulfilment task, not a stage.
        if ($request->filled('card_status')) {
            match ($request->card_status) {
                'requested' => $query->whereNotNull('card_requested_at')->whereNull('card_dispatched_at'),
                'dispatched' => $query->whereNotNull('card_dispatched_at'),
                default => null,
            };
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $digits = preg_replace('/\D+/', '', $search);
            $query->where(function ($q) use ($like, $digits) {
                $q->where('full_name', 'like', $like)->orWhere('counselor_code', 'like', $like)->orWhere('area', 'like', $like);
                if (strlen($digits) >= 4) {
                    $q->orWhere('mobile_number', 'like', '%' . substr($digits, -10) . '%');
                }
            });
        }

        $applications = $query->paginate(20)->withQueryString();
        $pendingCardRequests = MatchmakerApplication::whereNotNull('card_requested_at')->whereNull('card_dispatched_at')->count();
        $stageCounts = MatchmakerApplication::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);

        // A matchmaker account doesn't have to come through this pipeline:
        // admin can grant the role directly from Users > Roles. Shown as
        // their own section, always, regardless of the stage filter.
        $directRoleUsers = User::role('matchmaker')
            ->whereNotIn('id', MatchmakerApplication::whereNotNull('user_id')->pluck('user_id'))
            ->orderBy('name')
            ->get();

        // Everyone who can hold leads: certified (or still-working) counselors
        // with an account, plus direct-role accounts.
        $teamApps = MatchmakerApplication::with('user')->whereNotNull('user_id')
            ->whereNotIn('status', MatchmakerApplication::TERMINAL_EXIT_STATUSES)->get()
            ->filter(fn ($a) => $a->user && $a->user->is_active && $a->user->hasRole('matchmaker'))
            ->unique('user_id');
        $teamIds = $teamApps->pluck('user_id')->merge($directRoleUsers->pluck('id'))->unique()->values()->all();

        $cards = \App\Support\NcTeamStats::cards($teamIds, $range);
        $perUser = \App\Support\NcTeamStats::perUser($teamIds, $range['from'], $range['to']);
        $leaderboard = collect($teamApps->all())->map(fn ($a) => ['user' => $a->user, 'application' => $a])
            ->merge($directRoleUsers->map(fn ($u) => ['user' => $u, 'application' => null]))
            ->map(fn ($row) => $row + ['stats' => $perUser[$row['user']->id] ?? array_fill_keys(array_keys(\App\Support\NcTeamStats::METRICS), 0)])
            ->sortByDesc(fn ($row) => [$row['stats']['verified'], $row['stats']['registered'], $row['stats']['contacted'], $row['stats']['called']])
            ->values();
        // The search box narrows the leaderboard too (name, code, area, phone).
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $digits = preg_replace('/\D+/', '', $search);
            $leaderboard = $leaderboard->filter(function ($row) use ($needle, $digits) {
                $a = $row['application'];
                $hay = mb_strtolower(implode(' ', array_filter([$row['user']->name, $a?->full_name, $a?->counselor_code, $a?->area])));
                $phone = preg_replace('/\D+/', '', (string) ($a?->mobile_number ?? $row['user']->phone));

                return str_contains($hay, $needle) || (strlen($digits) >= 4 && str_contains($phone, substr($digits, -10)));
            })->values();
        }

        // Quick all-time figures per row of the pipeline list (leads held,
        // touched, status changes), batched (CounselorActivity::bulkFor()).
        $counselorIds = $applications->pluck('user_id')->merge($directRoleUsers->pluck('id'))->filter()->all();
        $activityStats = \App\Support\CounselorActivity::bulkFor($counselorIds);

        $ranges = collect(\App\Support\NcStats::RANGES)->map(fn ($k) => ['key' => $k, 'label' => \App\Support\NcStats::rangeLabel($k)]);

        return view('admin.matchmaker-applications.index', compact(
            'applications', 'directRoleUsers', 'pendingCardRequests', 'activityStats',
            'range', 'ranges', 'cards', 'leaderboard', 'stageCounts', 'search'
        ));
    }

    public function show(MatchmakerApplication $matchmakerApplication, \App\Services\Matchmaking\CounselorPerformanceCalculator $calculator)
    {
        $matchmakerApplication->load('user', 'reviewedBy');

        // Same numbers the counselor's own Performance page shows them —
        // admin previously had no visibility into this at all when
        // overriding a level manually, or judging whether an auto-promotion
        // (Console\Commands\PromoteEligibleCounselors) made sense.
        $performance = $matchmakerApplication->isCertified()
            ? $calculator->calculate($matchmakerApplication->user_id)
            : null;
        $levelProgress = $performance ? $matchmakerApplication->nextLevelProgress($performance['score'], $performance['stats']) : null;

        // Shown on the permanent-delete confirmation so admin isn't
        // guessing what "everything tied to this counselor" actually means.
        $leadCount = $matchmakerApplication->user_id
            ? Lead::where('assigned_to', $matchmakerApplication->user_id)->orWhere('created_by', $matchmakerApplication->user_id)->count()
            : 0;
        $commissionCount = $matchmakerApplication->user_id
            ? \App\Models\CommissionLedgerEntry::where('matchmaker_id', $matchmakerApplication->user_id)->count()
            : 0;

        // Owner (21 Nov 2026): fuller leads/touched/status-changes/last-
        // activity breakdown for this one counselor's own page — visible at
        // every stage (not just certified, unlike $performance above).
        $activity = $matchmakerApplication->user ? \App\Support\CounselorActivity::detailFor($matchmakerApplication->user) : null;

        return view('admin.matchmaker-applications.show', [
            'application' => $matchmakerApplication,
            'performance' => $performance,
            'levelProgress' => $levelProgress,
            'leadCount' => $leadCount,
            'commissionCount' => $commissionCount,
            'activity' => $activity,
        ]);
    }

    public function updateStatus(Request $request, MatchmakerApplication $matchmakerApplication)
    {
        if ($matchmakerApplication->isTerminal()) {
            return back()->with('error', 'This application was already rejected or withdrawn.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:' . implode(',', array_keys(MatchmakerApplication::STEPS))],
        ]);

        // The one hard gate in an otherwise-flexible pipeline — certifying
        // someone who never actually accepted the Agreement/NDA themselves
        // is exactly the gap this module exists to close. A friendly
        // redirect-back, not abort_if(), so this reaches the page's own
        // flash-message convention instead of Laravel's generic 422 page.
        if ($validated['status'] === 'certified' && !$matchmakerApplication->hasAcceptedAgreementAndNda()) {
            return back()->with('error', 'This applicant hasn\'t accepted the Nikah Counselor Agreement and NDA yet — send them the agreement link first.');
        }

        $wasCertified = $matchmakerApplication->isCertified();

        $matchmakerApplication->update([
            'status' => $validated['status'],
            'reviewed_by' => auth()->id(),
        ]);

        // Trainee NC-app access (15 Nov 2026 addendum): moving into Training/
        // Assessed/Probation grants matchmaker_trainee the same way
        // certify() grants matchmaker — safe to re-run on an unchanged
        // value (e.g. admin re-saving an already-Training application just
        // to backfill its account), since assignRole() is itself guarded.
        // Moving anywhere else (back before Training, or certified, which
        // certify() already handles) drops matchmaker_trainee — a revert
        // should mean no app access below that stage, same as it would for
        // someone who'd never reached Training at all.
        $traineeStages = ['training', 'assessed', 'probation'];

        if (in_array($validated['status'], $traineeStages, true)) {
            $this->grantTraineeAccess($matchmakerApplication);
        } elseif ($validated['status'] === 'certified') {
            if (!$wasCertified) {
                $this->certify($matchmakerApplication);
            }
        } elseif ($matchmakerApplication->user?->hasRole('matchmaker_trainee')) {
            $matchmakerApplication->user->removeRole('matchmaker_trainee');
        }

        return back()->with('status', 'Stage updated to "' . MatchmakerApplication::STEPS[$validated['status']] . '".');
    }

    public function updateLevel(Request $request, MatchmakerApplication $matchmakerApplication)
    {
        abort_unless($matchmakerApplication->isCertified(), 422, 'Only certified counselors have a public level.');

        $validated = $request->validate([
            'level' => ['required', 'in:' . implode(',', array_keys(MatchmakerApplication::LEVELS))],
        ]);

        $matchmakerApplication->update($validated);

        return back()->with('status', 'Level updated to "' . MatchmakerApplication::LEVELS[$validated['level']] . '".');
    }

    // Sensitive identity documents — never exposed via a plain public
    // Storage::url() (the disk is 'private'), streamed through this
    // permission-gated route instead, same spirit as NikahFileController.
    public function file(MatchmakerApplication $matchmakerApplication, string $type)
    {
        abort_unless(in_array($type, ['selfie_photo', 'cnic_front_image', 'cnic_back_image'], true), 404);

        $path = $matchmakerApplication->{$type};
        abort_unless($path && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->response($path);
    }

    // Certifying a counselor creates their account with an unguessable
    // random password nobody ever sees (RegistersMinimalUsers::
    // createMinimalUser()'s ?? Str::random(40) fallback) — unlike a client
    // registered through the walk-in wizard, nothing here ever sent the new
    // counselor a password-reset link, so there was no way for them to log
    // in until admin used this. Mirrors Matchmaker\ClientController::
    // setLoginPassword() exactly (same must_change_password prompt on
    // first login); the form's own "Generate" button fills in a random
    // password client-side so admin doesn't have to think one up.
    public function setPassword(Request $request, MatchmakerApplication $matchmakerApplication)
    {
        $user = $matchmakerApplication->user;
        abort_unless($user, 422, 'This application has no linked Sallaamti account yet — certify it first.');

        $validated = $request->validate([
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => true,
            'has_real_password' => true,
        ]);

        return back()->with('status', 'Login password set — share it with the counselor now.');
    }

    public function reject(Request $request, MatchmakerApplication $matchmakerApplication)
    {
        abort_if($matchmakerApplication->isTerminal(), 422, 'This application was already rejected or withdrawn.');

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $wasCertified = $matchmakerApplication->isCertified();

        $matchmakerApplication->update([
            'status' => 'rejected',
            'rejected_at' => now(),
            'reviewed_by' => auth()->id(),
            'notes' => $validated['notes'] ?? $matchmakerApplication->notes,
        ]);

        // Rejecting an application that had already reached 'certified'
        // used to leave the person's matchmaker role (and so their live
        // access to the NC app/web panel) completely untouched — the
        // pipeline status changed but nothing actually stopped them. See
        // deactivateCounselor() below for the normal way to do this now;
        // this is just a safety net for the rare case reject() is used on
        // an already-certified application instead.
        if ($wasCertified && $matchmakerApplication->user?->hasRole('matchmaker')) {
            $matchmakerApplication->user->removeRole('matchmaker');
        }
        // Unlike 'matchmaker' above, trainee access isn't gated on
        // $wasCertified — a rejected Training/Assessed/Probation applicant
        // never reaches certified at all, but still had real (if limited)
        // app access that must come off too.
        if ($matchmakerApplication->user?->hasRole('matchmaker_trainee')) {
            $matchmakerApplication->user->removeRole('matchmaker_trainee');
        }

        // Owner (21 Nov 2026): "agar koi NC reject ya deactivate ho to uski
        // tamam leads auto unassigned ho jani chahiye" — frees every lead
        // they're holding back into the unassigned pool immediately.
        $unassigned = $matchmakerApplication->user_id
            ? Lead::unassignAllFor($matchmakerApplication->user_id, 'Unassigned — counselor\'s application was rejected.')
            : 0;

        return back()->with('status', 'Application rejected.'
            . ($wasCertified ? ' Their counselor access has also been revoked.' : '')
            . ($unassigned ? " {$unassigned} lead(s) have been unassigned." : ''));
    }

    // Undoes an accidental/mistaken reject() — deliberately admin-only
    // (not the broader matchmaker-applications.manage permission the rest
    // of this controller uses), since reversing a rejection is a rarer,
    // more sensitive call than the routine stage/reject/withdraw actions.
    // reject() has no side effects beyond the row itself (no role granted/
    // revoked, no notification sent - see reject()'s own comment), so
    // there's nothing else to undo: just clear the rejection and drop the
    // application back to the first pipeline stage for admin to
    // re-advance manually via the existing "Move to Stage" control.
    public function reactivate(MatchmakerApplication $matchmakerApplication)
    {
        abort_unless(auth()->user()->hasRole('admin'), 403, 'Only an admin can reactivate a rejected application.');
        abort_unless($matchmakerApplication->status === 'rejected', 422, 'Only a rejected application can be reactivated.');

        $matchmakerApplication->update([
            'status' => 'applied',
            'rejected_at' => null,
            'reviewed_by' => auth()->id(),
            'notes' => trim(($matchmakerApplication->notes ? $matchmakerApplication->notes . "\n\n" : '')
                . 'Reactivated by ' . auth()->user()->name . ' on ' . now()->format('d M Y') . ' — moved back to "Application Received."'),
        ]);

        return back()->with('status', 'Application reactivated — back at "Application Received." Move it forward through the pipeline as needed.');
    }

    // 'withdrawn' has been in STATUSES/TERMINAL_EXIT_STATUSES since this
    // pipeline was built, but was never actually reachable — updateStatus()
    // only accepts STEPS values and reject() hard-codes 'rejected'. This is
    // the applicant's own choice to leave (they said so, on a call or in
    // writing), distinct from reject() being Sallaamti's decision that
    // they're not suitable — same terminal outcome, different reason on
    // record.
    public function withdraw(Request $request, MatchmakerApplication $matchmakerApplication)
    {
        abort_if($matchmakerApplication->isTerminal(), 422, 'This application was already rejected or withdrawn.');

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $wasCertified = $matchmakerApplication->isCertified();

        $matchmakerApplication->update([
            'status' => 'withdrawn',
            'withdrawn_at' => now(),
            'reviewed_by' => auth()->id(),
            'notes' => $validated['notes'] ?? $matchmakerApplication->notes,
        ]);

        // Same gap as reject() above — see that comment.
        if ($wasCertified && $matchmakerApplication->user?->hasRole('matchmaker')) {
            $matchmakerApplication->user->removeRole('matchmaker');
        }
        if ($matchmakerApplication->user?->hasRole('matchmaker_trainee')) {
            $matchmakerApplication->user->removeRole('matchmaker_trainee');
        }

        // Same auto-unassign as reject() above — see that comment.
        $unassigned = $matchmakerApplication->user_id
            ? Lead::unassignAllFor($matchmakerApplication->user_id, 'Unassigned — counselor withdrew their application.')
            : 0;

        return back()->with('status', 'Application marked as withdrawn.'
            . ($wasCertified ? ' Their counselor access has also been revoked.' : '')
            . ($unassigned ? " {$unassigned} lead(s) have been unassigned." : ''));
    }

    // The normal way to stop a *certified* counselor from acting live —
    // reject()/withdraw() above are really about the onboarding pipeline
    // (an applicant who never finished, or who pulled out), so this is
    // kept separate: it revokes the matchmaker role AND sets the user
    // inactive (is_active = false), which — since EnsureUserIsActiveApi /
    // the tokenResponse() check in AuthController — also now actually
    // blocks the NC mobile app, not just the admin/web matchmaker panel.
    // 'status' stays 'certified' (that's a true historical fact: they were
    // certified), the deactivation itself is tracked on the User, same as
    // any other account.
    public function deactivateCounselor(Request $request, MatchmakerApplication $matchmakerApplication)
    {
        abort_unless($matchmakerApplication->isCertified(), 422, 'Only a certified counselor can be deactivated this way.');
        $user = $matchmakerApplication->user;
        abort_unless($user, 422, 'This application has no linked account to deactivate.');
        abort_if($user->id === auth()->id(), 403, 'You cannot deactivate your own account.');

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        // update() silently no-ops here — is_active isn't in User::$fillable
        // (it's an auth-gate flag, not a profile field a mass-assignment
        // call should ever touch), so this used to report success while
        // leaving the account fully able to log in. forceFill() matches
        // User::deactivate()/reactivate()'s own pattern for the same reason.
        $user->forceFill(['is_active' => false])->save();
        if ($user->hasRole('matchmaker')) {
            $user->removeRole('matchmaker');
        }

        if ($validated['notes'] ?? null) {
            $matchmakerApplication->update([
                'notes' => trim(($matchmakerApplication->notes ? $matchmakerApplication->notes . "\n\n" : '')
                    . 'Deactivated by ' . auth()->user()->name . ' on ' . now()->format('d M Y') . ': ' . $validated['notes']),
            ]);
        }

        // Same auto-unassign as reject()/withdraw() above — see reject()'s comment.
        $unassigned = Lead::unassignAllFor($user->id, 'Unassigned — counselor was deactivated by admin.');

        return back()->with('status', $matchmakerApplication->full_name . ' has been deactivated — their account and NC app access are now blocked.'
            . ($unassigned ? " {$unassigned} lead(s) have been unassigned." : ''));
    }

    // Undoes deactivateCounselor() — re-activates the account and restores
    // the matchmaker role, since we know (from counselor_code/certified_at
    // already being on record) this was a genuine certified counselor, not
    // a fresh grant.
    public function reactivateCounselor(MatchmakerApplication $matchmakerApplication)
    {
        abort_unless($matchmakerApplication->isCertified(), 422, 'Only a certified counselor can be reactivated this way.');
        $user = $matchmakerApplication->user;
        abort_unless($user, 422, 'This application has no linked account to reactivate.');

        // Same mass-assignment gap as deactivateCounselor() above.
        $user->forceFill(['is_active' => true])->save();
        if (!$user->hasRole('matchmaker')) {
            $user->assignRole('matchmaker');
        }

        return back()->with('status', $matchmakerApplication->full_name . ' has been reactivated — their account and NC app access are restored.');
    }

    // Marks a counselor's physical ID card as printed and mailed — set
    // from the app's "Request Card Dispatch" button (card_requested_at),
    // this is admin confirming the physical follow-through actually
    // happened. No further automation past this point (no courier
    // integration) — it's a manual record of a manual task.
    public function markCardDispatched(MatchmakerApplication $matchmakerApplication)
    {
        $matchmakerApplication->update(['card_dispatched_at' => now()]);

        return back()->with('status', 'Card marked as dispatched.');
    }

    // Generates (or regenerates, if suspected leaked) the signed link the
    // applicant uses to actually read and accept the Nikah Counselor
    // Agreement + NDA themselves — see Public\MatchmakerAgreementController.
    public function sendAgreementLink(MatchmakerApplication $matchmakerApplication)
    {
        // 24 random alnum chars (~142 bits of entropy) is already far more
        // than enough for a single-use, database-checked secret — kept
        // shorter than the old 40 chars so the shareable link stays clean
        // for WhatsApp/social use instead of looking like a spam link.
        $matchmakerApplication->update(['agreement_link_token' => Str::random(24)]);

        return back()->with('status', 'Agreement link ready — copy it below and send it to ' . $matchmakerApplication->full_name . '. They\'ll need the last 7 digits of their mobile number to open it, every time.');
    }

    public static function agreementLink(MatchmakerApplication $application): ?string
    {
        if (!$application->agreement_link_token) {
            return null;
        }

        return route('public.matchmaker-agreement.show', ['matchmakerApplication' => $application->id, 't' => $application->agreement_link_token]);
    }

    // Creates the account (if the applicant didn't already have one),
    // grants the real 'matchmaker' role for the first time (see hiring
    // document's "don't allow instant → dashboard" rule — this is the one
    // moment that actually happens), mints their MM-PK-###### counselor
    // code, and issues the certificate through the exact same
    // Certificate/DomPDF/verify() pipeline the volunteer ID card already
    // uses (VolunteerAdminController::approve()).
    // Shared by certify() and grantTraineeAccess() — finds or creates the
    // real Sallaamti account this application belongs to, and applies the
    // password the applicant chose at apply time if this is a brand-new
    // account. Whoever calls this still owns deciding which role to grant.
    private function resolveOrCreateUser(MatchmakerApplication $application): User
    {
        $user = $application->user;

        // An applicant with no user_id yet (the normal case — the public
        // application form never requires signing in first) used to always
        // get a BRAND NEW account here, even when they already had a real
        // Sallaamti account under the same email (e.g. from the member
        // app). That left the new role and (for certify()) the Certificate
        // row attached to a phantom duplicate account the person never
        // actually logs into — their real account shows no certificate and
        // the app's "download certificate" 404s. Matching by email first
        // (now required on the application form) attaches to the real
        // account instead of creating a second one.
        if (!$user && $application->email) {
            $user = User::where('email', $application->email)->first();

            if ($user) {
                $application->update(['user_id' => $user->id]);
            }
        }

        if (!$user) {
            $user = $this->createMinimalUser($application->full_name, $application->email, $application->mobile_number);

            // The applicant chose this password at apply time, before this
            // account existed — createMinimalUser() just gave it a random
            // one since it has no idea this application's stored hash is
            // meant for it. Set directly (already hashed, so not passed
            // through Hash::make() again) rather than through the trait,
            // which has no "already hashed" option and whose other callers
            // (client walk-in, member registration) have no equivalent of
            // their own to pass either.
            if ($application->pending_password) {
                $user->forceFill(['password' => $application->pending_password, 'has_real_password' => true])->save();
            }

            $application->update(['user_id' => $user->id, 'pending_password' => null]);
        }

        // Same both-directions-if-empty sync ProfileController uses for city —
        // gender is collected on the application but lives only on User.
        if (!$user->gender && $application->gender) {
            $user->update(['gender' => $application->gender]);
        }

        return $user;
    }

    // Addendum (15 Nov 2026, owner approved): an application sitting at
    // Training/Assessed/Probation no longer has to wait at a dead "under
    // review" screen until certify() — it gets real, limited NC-app access
    // now, via the lighter 'matchmaker_trainee' role (see
    // MatchmakerStageAccess for exactly what that unlocks per stage).
    // Upgraded to the full 'matchmaker' role at certify(); dropped entirely
    // if the application moves back before Training, or is rejected/
    // withdrawn.
    private function grantTraineeAccess(MatchmakerApplication $application): void
    {
        $user = $this->resolveOrCreateUser($application);

        if (!$user->hasRole('matchmaker_trainee') && !$user->hasRole('matchmaker')) {
            $user->assignRole('matchmaker_trainee');
        }
    }

    private function certify(MatchmakerApplication $application): void
    {
        $user = $this->resolveOrCreateUser($application);

        if (!$user->hasRole('matchmaker')) {
            $user->assignRole('matchmaker');
        }
        if ($user->hasRole('matchmaker_trainee')) {
            $user->removeRole('matchmaker_trainee');
        }

        if (!$application->counselor_code) {
            $application->update([
                'counselor_code' => $this->generateCounselorCode(),
                'certified_at' => now(),
            ]);
        }

        $certificate = Certificate::firstOrCreate(
            ['user_id' => $user->id, 'type' => 'nikah_counselor_id'],
            [
                'course_id' => null,
                'title' => 'Sallaamti Certified Nikah Counselor',
                'certificate_number' => $application->counselor_code,
                'issued_by' => auth()->id(),
                'issued_at' => now(),
            ]
        );

        try {
            $user->notify(new NikahCounselorCertified($application, $certificate));
        } catch (\Throwable $e) {
            \Log::error('NikahCounselorCertified notification failed: ' . $e->getMessage());
        }
    }

    // Admin-only, permanent, unrecoverable — meant for cleaning up a
    // mistaken/test entry, not for offboarding a real counselor (that
    // permanently erases their CommissionLedgerEntry payout history along
    // with everything else). Deletes every Lead they created or were
    // assigned (which cascades to that lead's shortlist items, timeline,
    // requirements, consents, proposal batches, and messages via existing
    // DB foreign keys), then the application row itself, then the User
    // account (which separately cascades to their Certificate,
    // CommissionLedgerEntry, ProposalBatch, and MatchmakerReferral rows).
    // Client accounts/NikahProfiles those leads pointed at are untouched -
    // deleting a Lead only removes the counselor's own tracking of that
    // client relationship, never the client's own record.
    public function destroy(MatchmakerApplication $matchmakerApplication)
    {
        abort_unless(auth()->user()->hasRole('admin'), 403, 'Only an admin can permanently delete a Nikah Counselor.');

        $user = $matchmakerApplication->user;

        // The ledger table's own FK is cascadeOnDelete, so deleting $user
        // was assumed to take any commission rows with it — but a live
        // crash (commissions.ledger reading a since-deleted matchmaker's
        // name) showed rows surviving a past delete here anyway, orphaned
        // rather than removed. Rather than trust the DB-level cascade to
        // behave correctly this time either, block the permanent delete
        // outright once real commission history exists — that's exactly
        // the "transparent trail" this table exists for (see its own
        // migration comment), and it shouldn't be erasable by deleting an
        // unrelated row. deactivateCounselor() above is the correct way to
        // cut off a counselor who has history; this stays for a genuine
        // mistaken/test entry with nothing to lose.
        if ($user && CommissionLedgerEntry::where('matchmaker_id', $user->id)->exists()) {
            return back()->with('error', 'This counselor has commission history — permanently deleting them would break that record. Use "Deactivate Counselor" instead to cut off their access.');
        }

        DB::transaction(function () use ($matchmakerApplication, $user) {
            if ($user) {
                Lead::where('assigned_to', $user->id)->orWhere('created_by', $user->id)->delete();
            }

            $matchmakerApplication->delete();

            $user?->delete();
        });

        return redirect()->route('admin.matchmaker-applications.index')->with('status', 'Nikah Counselor permanently deleted.');
    }

    private function generateCounselorCode(): string
    {
        $lastNumber = MatchmakerApplication::whereNotNull('counselor_code')
            ->get()
            ->map(fn ($a) => (int) substr($a->counselor_code, -6))
            ->max() ?? 0;

        return 'MM-PK-' . str_pad($lastNumber + 1, 6, '0', STR_PAD_LEFT);
    }
}
