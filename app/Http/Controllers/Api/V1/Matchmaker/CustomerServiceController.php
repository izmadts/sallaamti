<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\NikahProfile;
use App\Support\CustomerService;
use App\Support\ProfileVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * NC app: customer service (CSR) verify queue + Verify/Reject (owner, 25 Dec 2026,
 * audit CS2 option b). New endpoints only; nothing existing changes shape.
 * The website has the same thing at /matchmaker/verify-queue.
 */
class CustomerServiceController extends Controller
{
    private function ensureCsr(Request $request): void
    {
        abort_unless(CustomerService::isCsr($request->user()), 403, __('db.Only customer service can do this.'));
    }

    public function queue(Request $request): JsonResponse
    {
        $this->ensureCsr($request);

        $profiles = ProfileVerification::queue()->paginate(20);
        $leads = Lead::with('assignedTo:id,name')->whereIn('nikah_profile_id', $profiles->pluck('id'))->get()->keyBy('nikah_profile_id');

        return response()->json([
            'data' => $profiles->getCollection()->map(fn (NikahProfile $p) => [
                'profile_id' => $p->id,
                'name' => $p->user?->name,
                'gender' => $p->user?->gender,
                'age' => $p->age,
                'city' => $p->city,
                'payment_status' => $p->payment_status,
                'ready_to_verify' => $p->payment_status === 'confirmed',
                'payment_submitted_at' => $p->payment_submitted_at?->toIso8601String(),
                'lead_id' => $leads[$p->id]->id ?? null,
                'counselor' => $leads[$p->id]?->assignedTo?->name ?? null,
                // 29 Dec 2026: the receipt to check, and this CR check so far.
                'payment_amount' => $p->payment_amount,
                'payment_method' => $p->payment_method,
                'payment_reference' => $p->payment_reference,
                'has_receipt' => (bool) $p->payment_screenshot,
                'receipt_url' => $p->payment_screenshot ? route('api.v1.matchmaker.csr.receipt', $p) : null,
                'duplicate_receipt' => $p->duplicatePaymentProfiles()->isNotEmpty(),
                'csr_check' => $p->csr_check,
                'csr_check_note' => $p->csr_check_note,
                'csr_checked_at' => $p->csr_checked_at?->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $profiles->currentPage(), 'last_page' => $profiles->lastPage(), 'total' => $profiles->total()],
        ]);
    }

    public function approve(Request $request, NikahProfile $profile): JsonResponse
    {
        $this->ensureCsr($request);
        // Owner, 29 Dec 2026: customer service checks; the admin gives the final verify.
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        ProfileVerification::csrCheck($profile, 'ok', $note, $request->user());

        return response()->json(['message' => __('db.Marked as checked. The admin will confirm and verify it.'), 'csr_check' => 'ok']);
    }

    // The fee receipt image, for customer service only.
    public function receipt(Request $request, NikahProfile $profile)
    {
        $this->ensureCsr($request);
        abort_unless($profile->payment_screenshot, 404);

        return \Illuminate\Support\Facades\Storage::disk('private')->response($profile->payment_screenshot);
    }

    public function reject(Request $request, NikahProfile $profile): JsonResponse
    {
        $this->ensureCsr($request);
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:5', 'max:500']]);
        ProfileVerification::csrCheck($profile, 'problem', $data['rejection_reason'], $request->user());

        return response()->json(['message' => __('db.Problem noted. The admin will see your note before deciding.'), 'csr_check' => 'problem']);
    }
}
