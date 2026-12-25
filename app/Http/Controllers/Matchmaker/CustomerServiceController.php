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

    public function approve(NikahProfile $profile)
    {
        $this->ensureCsr();
        ProfileVerification::approve($profile, auth()->user());

        return back()->with('status', __('db.Profile verified. The member and their counselor can now start matchmaking.'));
    }

    public function reject(Request $request, NikahProfile $profile)
    {
        $this->ensureCsr();
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:5', 'max:500']]);
        ProfileVerification::reject($profile, $data['rejection_reason'], auth()->user());

        return back()->with('status', __('db.Profile rejected. The member has been told why.'));
    }
}
