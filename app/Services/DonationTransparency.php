<?php

namespace App\Services;

use App\Models\Donation;
use App\Models\DonationAllocation;
use App\Models\DonationFund;
use App\Models\FundExpense;
use App\Notifications\DonationUsed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Donation transparency (levels plan, owner 5-6 Dec 2026).
 *
 * Every confirmed donation goes into the fund the donor chose. When the admin
 * records an expense from a fund, it is paid from that fund's donations in
 * the order they were confirmed ("first in, first used"), so nobody has to
 * match each donation by hand. A donor sees where their money went, with the
 * receipt, and gets a notification when it is used. The public page shows
 * only fund totals and expenses with receipts, never a donor or an amount
 * given, and never the people helped.
 */
class DonationTransparency
{
    public static function ready(): bool
    {
        return Schema::hasTable('donation_allocations');
    }

    public static function register(): void
    {
        // A donation confirmed, or taken back: redo that fund's matching.
        Donation::saved(function (Donation $d) {
            if (! self::ready() || ! $d->fund_id) {
                return;
            }
            if ($d->wasChanged('payment_status') || $d->wasChanged('fund_id') || $d->wasRecentlyCreated) {
                if ($d->payment_status !== 'confirmed') {
                    DonationAllocation::where('donation_id', $d->id)->delete();
                }
                self::allocate((int) $d->fund_id);
                if ($d->wasChanged('fund_id') && $d->getOriginal('fund_id')) {
                    DonationAllocation::where('donation_id', $d->id)->whereHas('expense', fn ($q) => $q->where('fund_id', '!=', $d->fund_id))->delete();
                    self::allocate((int) $d->getOriginal('fund_id'));
                }
            }
        });
    }

    /** Unused part of each confirmed donation in a fund, oldest first. */
    private static function remainingDonations(int $fundId)
    {
        $used = DonationAllocation::query()->selectRaw('donation_id, SUM(amount) as used')->groupBy('donation_id')->pluck('used', 'donation_id');

        return Donation::where('fund_id', $fundId)->where('payment_status', 'confirmed')
            ->orderByRaw('COALESCE(payment_confirmed_at, created_at)')->orderBy('id')->get()
            ->map(fn (Donation $d) => [$d, round((float) $d->amount - (float) ($used[$d->id] ?? 0), 2)])
            ->filter(fn ($p) => $p[1] > 0.004)->values();
    }

    /**
     * Pay a fund's expenses from its donations, oldest to oldest, and tell
     * each donor when their money was used. Safe to run any time.
     */
    public static function allocate(int $fundId): void
    {
        if (! self::ready()) {
            return;
        }
        DB::transaction(function () use ($fundId) {
            $donations = self::remainingDonations($fundId)->all();
            $i = 0;
            $expenses = FundExpense::where('fund_id', $fundId)->orderBy('spent_on')->orderBy('id')->withSum('allocations', 'amount')->get();
            foreach ($expenses as $e) {
                $need = round((float) $e->amount - (float) ($e->allocations_sum_amount ?? 0), 2);
                while ($need > 0.004 && isset($donations[$i])) {
                    [$d, $left] = $donations[$i];
                    $take = min($need, $left);
                    DonationAllocation::create(['donation_id' => $d->id, 'fund_expense_id' => $e->id, 'amount' => $take]);
                    $need = round($need - $take, 2);
                    $left = round($left - $take, 2);
                    if ($left <= 0.004) {
                        $i++;
                    } else {
                        $donations[$i][1] = $left;
                    }
                }
            }
        });
        self::notifyDonors();
    }

    /** One notification per donation per expense, once. */
    private static function notifyDonors(): void
    {
        $pending = DonationAllocation::whereNull('notified_at')->with(['donation.user', 'expense'])->get();
        foreach ($pending as $a) {
            $user = $a->donation?->user;
            if ($user && $a->expense) {
                try {
                    $user->notify(new DonationUsed($a->donation, $a->expense, (float) $a->amount));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $a->forceFill(['notified_at' => now()])->saveQuietly();
        }
    }

    /** A donation's uses, for the donor. */
    public static function usesOf(Donation $d, ?string $lang = null): array
    {
        if (! self::ready()) {
            return ['used' => 0, 'percent' => 0, 'items' => []];
        }
        $items = $d->allocations()->with('expense')->get()->sortBy(fn ($a) => $a->expense?->spent_on)->values()
            ->map(fn (DonationAllocation $a) => [
                'amount' => (float) $a->amount,
                'date' => $a->expense?->spent_on?->toDateString(),
                'title' => $a->expense?->title($lang),
                'receipt_url' => $a->expense?->receiptUrl(),
                'photo_url' => $a->expense?->workPhotoUrl(),
            ])->all();
        $used = array_sum(array_column($items, 'amount'));
        $amount = (float) $d->amount;

        return [
            'used' => round($used, 2),
            'percent' => $amount > 0 ? (int) min(100, floor(100 * $used / $amount)) : 0,
            'items' => $items,
        ];
    }

    /** Fund totals for the public page and the admin: received, spent, left. */
    public static function fundTotals(): array
    {
        $received = Donation::where('payment_status', 'confirmed')->groupBy('fund_id')->selectRaw('fund_id, SUM(amount) as s')->pluck('s', 'fund_id');
        $spent = FundExpense::groupBy('fund_id')->selectRaw('fund_id, SUM(amount) as s')->pluck('s', 'fund_id');
        $donors = Donation::where('payment_status', 'confirmed')->groupBy('fund_id')->selectRaw('fund_id, COUNT(*) as n')->pluck('n', 'fund_id');

        return DonationFund::orderBy('sort_order')->get()->map(fn (DonationFund $f) => [
            'fund' => $f,
            'received' => (float) ($received[$f->id] ?? 0),
            'spent' => (float) ($spent[$f->id] ?? 0),
            'left' => (float) ($received[$f->id] ?? 0) - (float) ($spent[$f->id] ?? 0),
            'donations' => (int) ($donors[$f->id] ?? 0),
        ])->all();
    }
}
