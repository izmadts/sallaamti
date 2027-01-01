<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommissionWithdrawal;
use App\Support\CommissionWithdrawals;
use Illuminate\Http\Request;

/**
 * Owner, 1 Jan 2027: Commission > Withdrawals. A counselor asks once their
 * approved commission reaches the minimum (Admin > Settings); the admin
 * sends the money, then marks it paid with the reference (the entries
 * become paid), or rejects it with a reason (the entries are free again).
 */
class CommissionWithdrawalController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['requested', 'paid', 'rejected'], true) ? $request->query('status') : 'requested';

        $withdrawals = CommissionWithdrawals::enabled()
            ? CommissionWithdrawal::with(['matchmaker:id,name,phone,email', 'handledBy:id,name'])
                ->where('status', $status)->latest()->paginate(30)->withQueryString()
            : collect();

        $counts = CommissionWithdrawals::enabled()
            ? CommissionWithdrawal::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
            : collect();

        return view('admin.commissions.withdrawals', [
            'withdrawals' => $withdrawals,
            'status' => $status,
            'counts' => $counts,
            'minimum' => CommissionWithdrawals::minimum(),
        ]);
    }

    public function paid(Request $request, CommissionWithdrawal $withdrawal)
    {
        abort_if((int) $withdrawal->matchmaker_id === (int) auth()->id(), 403, 'You cannot pay your own withdrawal.');
        $data = $request->validate(['payment_reference' => ['required', 'string', 'max:255']],
            ['payment_reference.required' => 'Write the transaction ID / reference of the transfer you sent.']);

        CommissionWithdrawals::markPaid($withdrawal, $request->user(), $data['payment_reference']);

        return back()->with('status', 'Marked as paid (Rs '.number_format((float) $withdrawal->amount).'). The counselor has been told.');
    }

    public function reject(Request $request, CommissionWithdrawal $withdrawal)
    {
        abort_if((int) $withdrawal->matchmaker_id === (int) auth()->id(), 403, 'You cannot handle your own withdrawal.');
        $data = $request->validate(['reject_reason' => ['required', 'string', 'max:500']],
            ['reject_reason.required' => 'Write why, so the counselor knows what to fix.']);

        CommissionWithdrawals::reject($withdrawal, $request->user(), $data['reject_reason']);

        return back()->with('status', 'Request rejected. The counselor has been told and can ask again.');
    }
}
