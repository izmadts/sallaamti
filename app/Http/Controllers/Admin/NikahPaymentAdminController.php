<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RecordsCommission;
use App\Http\Controllers\Controller;
use App\Models\NikahProfile;
use App\Models\User;
use App\Notifications\NewNikahProfilePendingVerification;
use App\Notifications\NikahPaymentConfirmed;
use App\Notifications\NikahPaymentRejected;
use App\Services\ImageOptimizer;
use App\Services\MetaConversionsApi;
use Illuminate\Http\Request;

class NikahPaymentAdminController extends Controller
{
    use RecordsCommission;

    // All three confirm paths below (confirm(), bulkConfirm(), recordOffline())
    // end with this — the member isn't present in their own browser at the
    // moment admin clicks Confirm, so this has to be the server-side
    // Conversions API call, not a client-side Pixel event; see
    // MetaConversionsApi's own class docblock. Guarded by
    // payment_conversion_sent_at the same way registration_conversion_sent_at
    // guards the CompleteRegistration side — recordOffline() in particular
    // has no "already confirmed" status guard of its own.
    private function trackPurchaseConversion(NikahProfile $profile): void
    {
        if ($profile->payment_conversion_sent_at) {
            return;
        }

        $profile->update(['payment_conversion_sent_at' => now()]);

        app(MetaConversionsApi::class)->sendPurchase($profile);
    }

    // A profile whose verification was pulled only because its payment was
    // revoked (see reject()) goes back to the review queue once a new payment
    // is confirmed, instead of staying "rejected" with nothing left to fix.
    private function restoreVerificationAfterRepayment(NikahProfile $profile): void
    {
        if ($profile->verification_status === 'rejected'
            && str_starts_with((string) $profile->rejection_reason, 'Payment confirmation was revoked')) {
            $profile->update(['verification_status' => 'pending', 'rejection_reason' => null]);
        }
    }

    public function index(Request $request)
    {
        $profiles = NikahProfile::with(['user', 'paymentSubmittedBy', 'csrCheckedBy:id,name'])
            ->where('payment_status', 'submitted')
            // Checked by customer service first (29 Dec 2026).
            ->orderByRaw("CASE WHEN csr_check = 'ok' THEN 0 WHEN csr_check = 'problem' THEN 1 ELSE 2 END")
            ->latest()
            ->paginate(10);

        return view('admin.nikah.nikah-payments', compact('profiles'));
    }

    public function bulkConfirm(Request $request)
    {
        $request->validate(['profile_ids' => ['required', 'array'], 'profile_ids.*' => ['integer', 'exists:nikah_profiles,id']]);

        $profiles = NikahProfile::whereIn('id', $request->profile_ids)
            ->where('payment_status', 'submitted')
            ->get();

        // A receipt whose TID or picture is also on another profile is never
        // bulk-confirmed: admin opens it and decides one by one (20 Dec 2026).
        [$skipped, $profiles] = $profiles->partition(fn (NikahProfile $p) => $p->duplicatePaymentProfiles()->isNotEmpty());

        foreach ($profiles as $profile) {
            $profile->update(['payment_status' => 'confirmed', 'payment_confirmed_at' => now()]);
            $this->restoreVerificationAfterRepayment($profile);
            $this->recordVerifiedProfileCommission($profile);
            $this->trackPurchaseConversion($profile);

            try {
                $profile->user->notify(new NikahPaymentConfirmed);
            } catch (\Throwable $e) {
                \Log::error('NikahPaymentConfirmed notification failed: '.$e->getMessage());
            }

            if ($profile->verification_status === 'pending') {
                User::role('admin')->each(function ($admin) use ($profile) {
                    try {
                        $admin->notify(new NewNikahProfilePendingVerification($profile));
                    } catch (\Throwable $e) {
                        \Log::error('NewNikahProfilePendingVerification notification failed: '.$e->getMessage());
                    }
                });
            }
        }

        $back = back()->with('status', "{$profiles->count()} payment(s) confirmed.");

        return $skipped->isEmpty() ? $back : $back->with('warning', 'Not confirmed, same receipt or transaction ID found on another profile: #'.$skipped->pluck('id')->implode(', #').'. Check them one by one.');
    }

    // Owner, 29 Dec 2026: customer service checked it; the admin's final
    // step confirms the payment and verifies the profile in one click.
    public function confirmAndVerify(NikahProfile $profile)
    {
        if ($profile->payment_status === 'submitted') {
            $this->confirm($profile);
            $profile->refresh();
        }
        if ($profile->payment_status !== 'confirmed') {
            return back()->with('error', "This payment is {$profile->payment_status}, so the profile can't be verified.");
        }
        if ($profile->verification_status !== 'verified') {
            \App\Support\ProfileVerification::approve($profile, auth()->user());
        }

        return back()->with('status', 'Payment confirmed and profile verified.');
    }

    public function confirm(NikahProfile $profile)
    {
        // Mirror bulkConfirm()'s own guard: only a payment actually awaiting
        // review can be confirmed. Without this, a double-click / two admin
        // tabs re-sends the confirmation notification (and the "pending
        // verification" broadcast to every admin) on every click, and a
        // stale link could silently re-confirm a profile that was already
        // rejected with no new proof submitted.
        if ($profile->payment_status !== 'submitted') {
            return back()->with('error', "This payment is already {$profile->payment_status} — nothing to confirm.");
        }

        $profile->update(['payment_status' => 'confirmed', 'payment_confirmed_at' => now()]);
        $this->restoreVerificationAfterRepayment($profile);
        $this->recordVerifiedProfileCommission($profile);
        $this->trackPurchaseConversion($profile);

        try {
            $profile->user->notify(new NikahPaymentConfirmed);
        } catch (\Throwable $e) {
            \Log::error('NikahPaymentConfirmed notification failed: '.$e->getMessage());
        }

        if ($profile->verification_status === 'pending') {
            User::role('admin')->each(function ($admin) use ($profile) {
                try {
                    $admin->notify(new NewNikahProfilePendingVerification($profile));
                } catch (\Throwable $e) {
                    \Log::error('NewNikahProfilePendingVerification notification failed: '.$e->getMessage());
                }
            });
        }

        return back()->with('status', 'Payment confirmed.');
    }

    // Many members find it easier to just send their JazzCash/bank receipt
    // straight to us on WhatsApp or in person than to fill out the online
    // upload form. This records exactly that — admin enters what they were
    // told/shown and confirms the payment on the member's behalf, with the
    // same downstream effects (notify member, notify admins for review) as
    // a normal online submission.
    public function recordOffline(Request $request, NikahProfile $profile)
    {
        if ($profile->payment_status === 'confirmed') {
            return back()->with('error', 'Payment is already confirmed for this profile.');
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'in:whatsapp,cash,jazzcash,bank_transfer,other'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_screenshot' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('payment_screenshot')) {
            $validated['payment_screenshot'] = ImageOptimizer::store($request->file('payment_screenshot'), 'nikah/payments', 'private');
        }

        $validated['payment_status'] = 'confirmed';
        $validated['payment_confirmed_at'] = now();
        $validated['payment_amount'] = $profile->payment_amount ?: $profile->applicableVerificationFee();
        $validated['payment_rejection_reason'] = null;

        \DB::transaction(function () use ($profile, $validated) {
            $profile->update($validated);

            $profile->moderationNotes()->create([
                'admin_id' => auth()->id(),
                'note' => 'Payment recorded manually by admin — received via '.$validated['payment_method'].'.',
            ]);
        });

        $profile->refresh();
        $this->restoreVerificationAfterRepayment($profile);
        $this->recordVerifiedProfileCommission($profile->fresh());
        $this->trackPurchaseConversion($profile->fresh());

        try {
            $profile->user->notify(new NikahPaymentConfirmed);
        } catch (\Throwable $e) {
            \Log::error('NikahPaymentConfirmed notification failed: '.$e->getMessage());
        }

        if ($profile->verification_status === 'pending') {
            User::role('admin')->each(function ($admin) use ($profile) {
                try {
                    $admin->notify(new NewNikahProfilePendingVerification($profile));
                } catch (\Throwable $e) {
                    \Log::error('NewNikahProfilePendingVerification notification failed: '.$e->getMessage());
                }
            });
        }

        return back()->with('status', 'Payment recorded and confirmed for '.($profile->user?->name ?? 'the member').'.');
    }

    public function reject(Request $request, NikahProfile $profile)
    {
        $request->validate(['payment_rejection_reason' => 'required|string|max:500']);

        // Also doubles as "undo a mistaken Confirm" — this method has no
        // guard on the current payment_status, so it already works from
        // 'confirmed' as much as from 'submitted'.
        $wasConfirmed = $profile->payment_status === 'confirmed';

        $updates = [
            'payment_status' => 'rejected',
            'payment_rejection_reason' => $request->payment_rejection_reason,
        ];

        // If this payment was previously confirmed and the profile already went
        // through verification off the back of it, a retroactive rejection (e.g.
        // fraud discovered later, or undoing a mistaken confirm) must pull the
        // profile back out of the public browse results — verified status
        // can't outlive its own payment.
        if ($profile->verification_status === 'verified') {
            $updates['verification_status'] = 'rejected';
            $updates['rejection_reason'] = 'Payment confirmation was revoked: '.$request->payment_rejection_reason;
        }

        $profile->update($updates);

        $status = 'Payment rejected. User will need to resubmit.';

        if ($wasConfirmed) {
            $commissionResult = $this->voidCommissionFor(NikahProfile::class, $profile->id, 'verified_profile', 'Payment confirmation reversed: '.$request->payment_rejection_reason);

            $status = match ($commissionResult) {
                'voided' => 'Payment confirmation undone — the matchmaker\'s commission for it was voided too.',
                'already_paid' => 'Payment confirmation undone — but a commission for it was already marked Paid. That will need to be clawed back manually.',
                default => 'Payment confirmation undone.',
            };
        }

        try {
            $profile->user->notify(new NikahPaymentRejected($profile));
        } catch (\Throwable $e) {
            \Log::error('NikahPaymentRejected notification failed: '.$e->getMessage());
        }

        return back()->with('status', $status);
    }

    // The explicit, per-profile counterpart to the automatic "lazy" waiver
    // NikahProfileController::show() already applies when the fee is
    // globally $0 (site-wide disabled, or a 100% discount rule) — this is
    // for the one-off case: a specific member's fee waived for its own
    // reason (hardship, a goodwill gesture, a data-migration edge case),
    // with nothing on Settings changed for anyone else. fee_waived/
    // fee_waived_by/fee_waived_reason already existed on the schema and
    // were already displayed on this profile's own admin page — there was
    // just never an actual way to set them until now.
    //
    // Deliberately does NOT call recordVerifiedProfileCommission() or
    // trackPurchaseConversion() — both exist to record real revenue
    // events, and a flat-rate commission rule would otherwise still pay a
    // matchmaker a real amount for a profile that generated $0, which is
    // exactly the kind of mistake this is here to prevent.
    public function waive(Request $request, NikahProfile $profile)
    {
        abort_if($profile->payment_status === 'confirmed', 422, 'Payment is already confirmed for this profile — nothing to waive.');

        $validated = $request->validate(['fee_waived_reason' => ['required', 'string', 'max:500']]);

        $profile->update([
            'payment_status' => 'confirmed',
            'payment_amount' => 0,
            'payment_method' => 'waived',
            'payment_confirmed_at' => now(),
            'payment_rejection_reason' => null,
            'fee_waived' => true,
            'fee_waived_by' => auth()->id(),
            'fee_waived_reason' => $validated['fee_waived_reason'],
        ]);

        try {
            $profile->user->notify(new NikahPaymentConfirmed);
        } catch (\Throwable $e) {
            \Log::error('NikahPaymentConfirmed notification failed: '.$e->getMessage());
        }

        if ($profile->verification_status === 'pending') {
            User::role('admin')->each(function ($admin) use ($profile) {
                try {
                    $admin->notify(new NewNikahProfilePendingVerification($profile));
                } catch (\Throwable $e) {
                    \Log::error('NewNikahProfilePendingVerification notification failed: '.$e->getMessage());
                }
            });
        }

        return back()->with('status', 'Verification fee waived for '.($profile->user?->name ?? 'this member').' — their profile now shows as free on the app.');
    }
}
