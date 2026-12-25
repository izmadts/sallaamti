<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\User;
use App\Notifications\DonationReceived;
use App\Notifications\NewDonationReceived;
use App\Services\ImageOptimizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// The mobile-app side of DonationController (public web form) and
// DonationAdminController (admin review) — an authenticated member never
// needs to retype their name/email/phone (unlike the guest-oriented web
// form), and gets a history list the web version only exposes via a
// separate session-authenticated page.
class DonationController extends Controller
{
    private const PURPOSES = [
        ['value' => 'general', 'label' => 'General Fund'],
        ['value' => 'quran_education', 'label' => 'Quran Education'],
        ['value' => 'orphan_support', 'label' => 'Orphan Support'],
        ['value' => 'nikah_fund', 'label' => 'Nikah Fund'],
    ];

    private function payload(Donation $donation): array
    {
        return [
            'id' => $donation->id,
            'donation_number' => $donation->donation_number,
            'amount' => $donation->amount,
            'purpose' => $donation->purpose,
            'fund' => $donation->fund?->name(),
            // Where it was used, with receipts (donation transparency).
            'uses' => \App\Services\DonationTransparency::usesOf($donation),
            'message' => $donation->message,
            'payment_method' => $donation->payment_method,
            'payment_status' => $donation->payment_status,
            'payment_rejection_reason' => $donation->payment_rejection_reason,
            'is_anonymous' => (bool) $donation->is_anonymous,
            'created_at' => $donation->created_at,
        ];
    }

    // App builds from 62 send X-App-Build and show the fund names the server
    // sends. Older builds label choices from their own fixed list, so they
    // keep getting those (which map to funds when saved).
    public const FUNDS_FROM_BUILD = 62;

    public function meta(Request $request): JsonResponse
    {
        return response()->json([
            'tiers' => [500, 1000, 3000, 5000, 10000],
            // Funds (donation transparency). Same {value, label} shape as before.
            'purposes' => \App\Services\DonationTransparency::ready() && (int) $request->header('X-App-Build', 0) >= self::FUNDS_FROM_BUILD
                ? \App\Models\DonationFund::where('is_active', true)->orderBy('sort_order')->get()
                    ->map(fn ($f) => ['value' => $f->slug, 'label' => $f->name(), 'description' => $f->description()])->values()
                : array_values(array_filter(self::PURPOSES, fn ($p) => $p['value'] !== 'orphan_support')),
            'transparency_url' => route('transparency'),
            'payment_instructions' => [
                'bank_name' => setting('bank_name'),
                'bank_account_number' => setting('bank_account_number'),
                'bank_account_iban' => setting('bank_account_iban'),
                'account_title' => setting('site_name'),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $donations = $request->user()->donations()->latest()->get();

        return response()->json(['donations' => $donations->map(fn (Donation $d) => $this->payload($d))]);
    }

    public function store(Request $request): JsonResponse
    {
        // Spam (audit S1, 25 Dec 2026): at most 3 donations a day per account.
        if (\App\Support\SpamGuard::tooManyDonations($request)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => __('db.You have already sent 3 donations today. If this is a real payment, please WhatsApp us the receipt on 0339 1114962.')]);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:100'],
            'payment_method' => ['required', 'in:bank_transfer,international'],
            'payment_screenshot' => ['nullable', 'image', 'max:4096'],
            'purpose' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:1000'],
            'is_anonymous' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        $fields = [
            'user_id' => $user->id,
            'donor_name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'amount' => $validated['amount'],
            // Kept as sent (an older app labels it from its own list); the fund is what counts.
            'purpose' => $validated['purpose'] ?? 'general',
            'fund_id' => \App\Models\DonationFund::fromPurpose($validated['purpose'] ?? 'general')?->id,
            'message' => $validated['message'] ?? null,
            'payment_method' => $validated['payment_method'],
            // Matches the public web form: no free-text reference is
            // actually collected, admin verifies via the screenshot alone.
            'payment_reference' => 'pending-admin-verify',
            'payment_status' => 'submitted',
            'is_anonymous' => $request->boolean('is_anonymous'),
            'donation_number' => Donation::generateNumber(),
        ];

        if ($request->hasFile('payment_screenshot')) {
            $fields['payment_screenshot'] = ImageOptimizer::store($request->file('payment_screenshot'), 'donations/screenshots', 'private');
        }

        $donation = Donation::create($fields);

        try {
            $user->notify(new DonationReceived($donation));
        } catch (\Throwable $e) {
            \Log::error('DonationReceived notification failed: ' . $e->getMessage());
        }

        User::role('admin')->each(function (User $admin) use ($donation) {
            try {
                $admin->notify(new NewDonationReceived($donation));
            } catch (\Throwable $e) {
                \Log::error('NewDonationReceived notification failed: ' . $e->getMessage());
            }
        });

        return response()->json(['donation' => $this->payload($donation)], 201);
    }
}
