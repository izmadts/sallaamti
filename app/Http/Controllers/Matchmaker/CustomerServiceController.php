<?php

namespace App\Http\Controllers\Matchmaker;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\NikahProfile;
use App\Support\CustomerService;
use App\Support\ProfileVerification;
use Illuminate\Http\Request;

/**
 * Customer service (CSR) work in the matchmaker dashboard (owner, 25 Dec 2026,
 * audit CS2 option b): the list of clients waiting to be verified, and the
 * Verify / Reject buttons. Fee receipts are uploaded with the existing
 * matchmaker.nikah.payment.submit route; admin still confirms the payment.
 */
class CustomerServiceController extends Controller
{
    private function ensureCsr(): void
    {
        abort_unless(CustomerService::isCsr(auth()->user()) || auth()->user()->hasRole('admin'), 403, 'Only customer service can do this.');
    }

    public function queue(Request $request)
    {
        $this->ensureCsr();

        $profiles = ProfileVerification::queue()->paginate(20)->withQueryString();
        $leads = Lead::with('assignedTo:id,name')
            ->whereIn('nikah_profile_id', $profiles->pluck('id'))
            ->get()
            ->keyBy('nikah_profile_id');

        return view('matchmaker.customer-service.queue', compact('profiles', 'leads'));
    }

    // Owner, 29 Dec 2026: customer service checks, the admin decides. For a CR
    // "Verify" = "Checked ✓" and "Reject" = "Problem"; an admin keeps the
    // final buttons.
    public function approve(Request $request, NikahProfile $profile)
    {
        $this->ensureCsr();
        if (ProfileVerification::checksOnly(auth()->user())) {
            $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
            ProfileVerification::csrCheck($profile, 'ok', $note, auth()->user());

            return back()->with('status', __('db.Marked as checked. The admin will confirm and verify it.'));
        }
        ProfileVerification::approve($profile, auth()->user());

        return back()->with('status', __('db.Profile verified. The member and their counselor can now start matchmaking.'));
    }

    /**
     * Owner, 29 Dec 2026: a CR edits a client's Nikah profile the way the
     * admin does (same form, same save code), from the dashboard.
     */
    public function editProfile(NikahProfile $profile)
    {
        $this->ensureCsr();

        return view('admin.nikah.edit', [
            'profile' => $profile,
            'countries' => \App\Support\CountryStates::countries(),
            'countryStates' => \App\Support\CountryStates::map(),
            'editLayout' => 'matchmaker-layout',
            'updateUrl' => route('matchmaker.csr.profile.update', $profile),
            'backUrl' => route('matchmaker.nikah.show', $profile),
        ]);
    }

    public function updateProfile(Request $request, NikahProfile $profile)
    {
        $this->ensureCsr();

        return app(\App\Http\Controllers\Admin\NikahVerificationController::class)->update($request, $profile);
    }

    public function reject(Request $request, NikahProfile $profile)
    {
        $this->ensureCsr();
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:5', 'max:500']]);
        if (ProfileVerification::checksOnly(auth()->user())) {
            ProfileVerification::csrCheck($profile, 'problem', $data['rejection_reason'], auth()->user());

            return back()->with('status', __('db.Problem noted. The admin will see your note before deciding.'));
        }
        ProfileVerification::reject($profile, $data['rejection_reason'], auth()->user());

        return back()->with('status', __('db.Profile rejected. The member has been told why.'));
    }
}
