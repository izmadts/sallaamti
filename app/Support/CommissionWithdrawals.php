<?php

namespace App\Support;

use App\Models\CommissionLedgerEntry;
use App\Models\CommissionWithdrawal;
use App\Models\MatchmakerApplication;
use App\Models\User;
use App\Notifications\CommissionWithdrawalUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Owner, 1 Jan 2027: "NC jub 1000 Rs tak pohnch jain tu withdraw request
 * bhej skain" and "admin can set price in backend".
 *
 * Only approved commission can be withdrawn (pending entries are still
 * inside their check period). The approved entries go into the request, so
 * they can't be asked for twice; paying marks them paid, rejecting frees
 * them. One open request at a time.
 */
class CommissionWithdrawals
{
    public const DEFAULT_MIN = 1000;

    public static function enabled(): bool
    {
        return once(fn () => rescue(fn () => Schema::hasTable('commission_withdrawals'), false, false));
    }

    public static function minimum(): int
    {
        $min = (int) setting('nc_min_withdraw', self::DEFAULT_MIN);

        return $min > 0 ? $min : self::DEFAULT_MIN;
    }

    /** Approved entries not already inside an open request. */
    public static function availableEntries(int $userId)
    {
        $locked = self::enabled()
            ? CommissionWithdrawal::where('matchmaker_id', $userId)->where('status', 'requested')->pluck('entry_ids')->flatten()->map(fn ($id) => (int) $id)->all()
            : [];

        return CommissionLedgerEntry::where('matchmaker_id', $userId)
            ->where('status', 'approved')
            ->whereNull('voided_at')
            ->whereNull('flagged_at')
            ->when($locked, fn ($q) => $q->whereNotIn('id', $locked))
            ->get();
    }

    public static function open(int $userId): ?CommissionWithdrawal
    {
        return self::enabled() ? CommissionWithdrawal::where('matchmaker_id', $userId)->where('status', 'requested')->latest()->first() : null;
    }

    public static function payoutDetails(int $userId): array
    {
        $app = MatchmakerApplication::where('user_id', $userId)->latest()->first();

        return [
            'method' => $app?->payout_method,
            'account_title' => $app?->payout_account_title,
            'account_number' => $app?->payout_account_number,
            'bank_name' => $app?->payout_bank_name,
        ];
    }

    public static function payload(User $user): array
    {
        $available = (float) self::availableEntries($user->id)->sum('commission_amount');
        $open = self::open($user->id);
        $min = self::minimum();

        return [
            'enabled' => self::enabled(),
            'minimum' => $min,
            'available' => $available,
            'can_request' => self::enabled() && ! $open && $available >= $min,
            'remaining_to_minimum' => max(0, $min - $available),
            'open_request' => $open ? self::row($open) : null,
            'payout' => self::payoutDetails($user->id),
            'history' => self::enabled()
                ? CommissionWithdrawal::where('matchmaker_id', $user->id)->latest()->limit(20)->get()->map(fn ($w) => self::row($w))->values()->all()
                : [],
        ];
    }

    public static function row(CommissionWithdrawal $w): array
    {
        return [
            'id' => $w->id,
            'amount' => (float) $w->amount,
            'status' => $w->status,
            'payout_method' => $w->payout_method,
            'payout_account_number' => $w->payout_account_number,
            'payment_reference' => $w->payment_reference,
            'reject_reason' => $w->reject_reason,
            'created_at' => $w->created_at?->toIso8601String(),
            'handled_at' => $w->handled_at?->toIso8601String(),
        ];
    }

    /** @param array $payout method / account_title / account_number / bank_name (empty = from the application) */
    public static function request(User $user, array $payout = [], ?string $note = null): CommissionWithdrawal
    {
        return DB::transaction(function () use ($user, $payout, $note) {
            // One request at a time, even on a double tap.
            User::whereKey($user->id)->lockForUpdate()->first();
            if (self::open($user->id)) {
                throw ValidationException::withMessages(['amount' => __('db.You already have a withdrawal request waiting.')]);
            }

            $entries = self::availableEntries($user->id);
            $amount = (float) $entries->sum('commission_amount');
            $min = self::minimum();
            if ($amount < $min) {
                throw ValidationException::withMessages(['amount' => __('db.You can ask for a withdrawal once your approved commission reaches Rs :min.', ['min' => number_format($min)])]);
            }

            $saved = self::payoutDetails($user->id);
            $details = [
                'method' => ($payout['method'] ?? null) ?: $saved['method'],
                'account_title' => ($payout['account_title'] ?? null) ?: $saved['account_title'],
                'account_number' => ($payout['account_number'] ?? null) ?: $saved['account_number'],
                'bank_name' => ($payout['bank_name'] ?? null) ?: $saved['bank_name'],
            ];
            if (! $details['method'] || ! $details['account_number']) {
                throw ValidationException::withMessages(['payout_method' => __('db.Please add how you want to be paid (JazzCash, EasyPaisa or bank).')]);
            }

            $withdrawal = CommissionWithdrawal::create([
                'matchmaker_id' => $user->id,
                'amount' => $amount,
                'entry_ids' => $entries->pluck('id')->all(),
                'status' => 'requested',
                'payout_method' => $details['method'],
                'payout_account_title' => $details['account_title'],
                'payout_account_number' => $details['account_number'],
                'payout_bank_name' => $details['bank_name'],
                'note' => $note ? mb_substr(trim($note), 0, 500) : null,
            ]);
            rescue(fn () => AdminBadges::flush(), null, false);

            return $withdrawal;
        });
    }

    public static function markPaid(CommissionWithdrawal $w, User $admin, string $reference): void
    {
        abort_unless($w->status === 'requested', 422, 'This request was already handled.');

        DB::transaction(function () use ($w, $admin, $reference) {
            CommissionLedgerEntry::whereIn('id', $w->entry_ids ?: [0])->where('status', 'approved')
                ->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $admin->id]);
            $w->update(['status' => 'paid', 'payment_reference' => $reference, 'handled_by' => $admin->id, 'handled_at' => now()]);
        });
        rescue(fn () => AdminBadges::flush(), null, false);
        rescue(fn () => $w->matchmaker?->notify(new CommissionWithdrawalUpdate($w->fresh())), null, true);
    }

    public static function reject(CommissionWithdrawal $w, User $admin, string $reason): void
    {
        abort_unless($w->status === 'requested', 422, 'This request was already handled.');

        $w->update(['status' => 'rejected', 'reject_reason' => $reason, 'handled_by' => $admin->id, 'handled_at' => now()]);
        rescue(fn () => AdminBadges::flush(), null, false);
        rescue(fn () => $w->matchmaker?->notify(new CommissionWithdrawalUpdate($w->fresh())), null, true);
    }
}
