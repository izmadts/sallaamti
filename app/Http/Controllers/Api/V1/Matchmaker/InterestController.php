<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Concerns\SendsNikahInterest;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\NikahInterest;
use App\Models\NikahProfile;
use App\Support\ClientCandidatePool;
use Illuminate\Http\JsonResponse;

// Mutual-interest inbox aggregated across every profile the matchmaker can
// legitimately act on behalf of: profiles they personally registered
// (created_by) and profiles linked to a Lead assigned to them — mirrors
// Matchmaker\NikahBrowseController::acceptInterestOnBehalf/declineInterestOnBehalf's
// authorizeActionOnBehalf() rule, but as one combined list instead of the
// web's per-profile view (matchmaker.nikah.show).
class InterestController extends Controller
{
    use SendsNikahInterest;

    private function actionableProfileIds(): array
    {
        return ClientCandidatePool::clientProfileIds(auth()->user());
    }

    public function index(): JsonResponse
    {
        $isAdmin = auth()->user()->hasRole('admin');
        $mine = $isAdmin ? null : $this->actionableProfileIds();

        // Server error fix (2 Dec 2026): an interest whose sender or receiver
        // profile was deleted crashed the whole list; such rows are skipped.
        $query = NikahInterest::where('status', 'pending')->whereHas('sender')->whereHas('receiver')->with('sender.user', 'receiver.user');

        if (!$isAdmin) {
            $query->whereIn('receiver_profile_id', $mine);
        }

        $interests = $query->latest()->get();

        // 27 Dec 2026 (extra keys only; older NC builds read the old ones):
        // who sent what to whom, with both profiles, plus the interests my
        // clients sent in the last 60 days and the answer they got.
        $sentQuery = NikahInterest::whereHas('sender')->whereHas('receiver')->with('sender.user', 'receiver.user')
            ->where('created_at', '>=', now()->subDays(60));
        if (!$isAdmin) {
            $sentQuery->whereIn('sender_profile_id', $mine);
        }
        $sent = $sentQuery->latest()->limit(100)->get();

        $leadIds = Lead::whereIn('nikah_profile_id', $interests->pluck('receiver_profile_id')->merge($sent->pluck('sender_profile_id'))->unique())
            ->when(!$isAdmin, fn ($q) => $q->where('assigned_to', auth()->id()))
            ->pluck('id', 'nikah_profile_id');

        return response()->json([
            'interests' => $interests->map(fn ($i) => [
                'id' => $i->id,
                'status' => $i->status,
                'created_at' => $i->created_at->toIso8601String(),
                'receiver' => ['name' => $i->receiver->user?->name] + $this->clientPayload($i->receiver, $leadIds),
                'sender' => $this->otherPayload($i->sender),
            ]),
            'sent' => $sent->map(fn ($i) => [
                'id' => $i->id,
                'status' => $i->status,
                'created_at' => $i->created_at->toIso8601String(),
                'responded_at' => $i->responded_at?->toIso8601String(),
                'client' => ['name' => $i->sender->user?->name] + $this->clientPayload($i->sender, $leadIds),
                'other' => $this->otherPayload($i->receiver),
            ]),
        ]);
    }

    // My client's side: the counselor knows their own client.
    private function clientPayload(NikahProfile $p, $leadIds): array
    {
        return [
            'id' => $p->id,
            'lead_id' => $leadIds[$p->id] ?? null,
            'age' => $p->age,
            'city' => $p->city,
            'gender' => $p->user?->gender,
        ];
    }

    // The other side: the same redacted facts the counselor's candidate card
    // shows (no name, photo or contact); the full profile opens at
    // GET browse/{id} (ClientCandidatePool::visibleTo allows interest senders).
    private function otherPayload(NikahProfile $p): array
    {
        return [
            'id' => $p->id,
            'age' => $p->age,
            'city' => $p->city,
            'sect' => $p->sect,
            'gender' => $p->user?->gender,
            'height' => $p->height,
            'marital_status' => $p->marital_status,
            'education' => $p->education,
            'profession' => $p->profession,
            'verification_status' => $p->verification_status,
        ];
    }

    public function accept(NikahInterest $interest): JsonResponse
    {
        $this->authorizeActionOnBehalf($interest->receiver);

        abort_if($interest->status !== 'pending', 422, 'This interest has already been responded to.');
        abort_unless($interest->receiver->canInteract(), 422, "This client's own profile must be verified and payment confirmed before accepting interests.");

        $this->acceptNikahInterest($interest);

        return response()->json(['message' => __("db.Interest accepted on the client's behalf — contact details are now visible to both sides."), 'status' => 'accepted']);
    }

    public function decline(NikahInterest $interest): JsonResponse
    {
        $this->authorizeActionOnBehalf($interest->receiver);

        abort_if($interest->status !== 'pending', 422, 'This interest has already been responded to.');

        $this->declineNikahInterest($interest);

        return response()->json(['message' => __("db.Interest declined on the client's behalf."), 'status' => 'declined']);
    }

    private function authorizeActionOnBehalf(NikahProfile $profile): void
    {
        if (auth()->user()->hasRole('admin')) {
            return;
        }

        abort_unless(in_array((int) $profile->id, $this->actionableProfileIds(), true), 403, 'You can only act on behalf of clients you registered or are assigned to.');
    }
}
