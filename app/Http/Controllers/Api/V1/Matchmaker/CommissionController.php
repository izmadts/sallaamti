<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Controller;
use App\Models\CommissionLedgerEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Read-only mirror of Matchmaker\CommissionController (web) — own ledger
// entries + totals only. No approve/pay/flag actions here; those stay
// admin-only (Admin\CommissionController) and are never exposed to the app.
class CommissionController extends Controller
{
    public function index(): JsonResponse
    {
        $entries = CommissionLedgerEntry::with('nikahPackage', 'source')
            ->where('matchmaker_id', auth()->id())
            ->latest()
            ->paginate(25);

        $totals = [
            'pending' => CommissionLedgerEntry::where('matchmaker_id', auth()->id())->where('status', 'pending')->sum('commission_amount'),
            'approved' => CommissionLedgerEntry::where('matchmaker_id', auth()->id())->where('status', 'approved')->sum('commission_amount'),
            'paid' => CommissionLedgerEntry::where('matchmaker_id', auth()->id())->where('status', 'paid')->sum('commission_amount'),
        ];

        return response()->json([
            'entries' => collect($entries->items())->map(fn ($e) => [
                'id' => $e->id,
                'rule_type' => $e->rule_type,
                'package' => $e->nikahPackage?->name,
                'is_renewal' => $e->is_renewal,
                'tier_at_time' => $e->tier_at_time,
                'commission_amount' => $e->commission_amount,
                'status' => $e->status,
                'is_flagged' => $e->isFlagged(),
                'flag_reason' => $e->flag_reason,
                'notes' => $e->notes,
                'eligible_at' => $e->eligible_at?->toIso8601String(),
                'created_at' => $e->created_at->toIso8601String(),
            ]),
            'current_page' => $entries->currentPage(),
            'last_page' => $entries->lastPage(),
            'total' => $entries->total(),
            'totals' => $totals,
        ]);
    }

    // Owner, 1 Jan 2027: withdraw approved commission once it reaches the
    // admin's minimum (App\Support\CommissionWithdrawals).
    public function withdrawals(Request $request): JsonResponse
    {
        return response()->json(\App\Support\CommissionWithdrawals::payload($request->user()));
    }

    public function requestWithdrawal(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payout_method' => ['nullable', 'in:bank_transfer,jazzcash,easypaisa'],
            'payout_account_title' => ['nullable', 'string', 'max:255'],
            'payout_account_number' => ['nullable', 'string', 'max:64'],
            'payout_bank_name' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $w = \App\Support\CommissionWithdrawals::request($request->user(), [
            'method' => $data['payout_method'] ?? null,
            'account_title' => $data['payout_account_title'] ?? null,
            'account_number' => $data['payout_account_number'] ?? null,
            'bank_name' => $data['payout_bank_name'] ?? null,
        ], $data['note'] ?? null);

        return response()->json([
            'message' => __('db.Your withdrawal request for Rs :amount has been sent. The office will send the money soon.', ['amount' => number_format((float) $w->amount)]),
        ] + \App\Support\CommissionWithdrawals::payload($request->user()), 201);
    }
}
