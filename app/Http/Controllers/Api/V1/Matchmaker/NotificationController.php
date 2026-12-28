<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Surfaces the counselor's own Laravel notifications (already written to
// the `notifications` table by the `database` channel every counselor-
// relevant Notification class already uses — see FcmChannel's sibling
// channel entries) as a real in-app inbox, so the bell icon's badge means
// "you have unread notifications," not some unrelated dashboard stat.
class NotificationController extends Controller
{
    // Owner (28 Nov 2026): the Nikah Counselor app was listing the user's
    // member-app notifications too (Nikah interests, payments, Quran Live,
    // Wall …) — a counselor who also has a member profile saw both. Only the
    // counselor-work notifications belong in this inbox.
    private const NC_TYPES = [
        \App\Notifications\CounselorLevelPromoted::class,
        \App\Notifications\LeadsBatchAssigned::class,
        \App\Notifications\LeadClientMessageReceived::class,
        \App\Notifications\LeadReopenDecided::class,
        \App\Notifications\MatchmakerClientHired::class,
        \App\Notifications\MatchmakerClientRegistered::class,
        \App\Notifications\MatchmakerCommissionEarned::class,
        \App\Notifications\MatchmakerConsentResponded::class,
        \App\Notifications\MatchmakerLeadAssigned::class,
        \App\Notifications\MatchmakerMutualInterestFormed::class,
        \App\Notifications\MatchmakerProposalResponded::class,
        \App\Notifications\NikahCounselorCertified::class,
        \App\Notifications\ProposalBatchApprovalRejected::class,
        \App\Notifications\ProposalBatchAwaitingApproval::class,
        \App\Notifications\TrainingAssessmentPassed::class,
    ];

    private function mine(Request $request)
    {
        return $request->user()->notifications()->whereIn('type', self::NC_TYPES);
    }

    public function index(Request $request): JsonResponse
    {
        $notifications = $this->mine($request)->paginate(20);

        return response()->json([
            'notifications' => $notifications->map(fn ($n) => [
                'id' => $n->id,
                'type' => $n->data['type'] ?? null,
                'message' => $n->data['message'] ?? null,
                'url' => $n->data['url'] ?? null,
                // The whole row (lead_id etc.), so the app opens the exact
                // client even for notices that carry no url (22 Dec 2026).
                'data' => $n->data,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at->toIso8601String(),
            ]),
            'unread_count' => $this->mine($request)->whereNull('read_at')->count(),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->mine($request)->whereNull('read_at')->count()]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = $this->mine($request)->where('id', $id)->firstOrFail();
        $notification->markAsRead();

        return response()->json(['status' => 'ok']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        // Only this inbox's own notifications — the member app keeps its own
        // unread state.
        $this->mine($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['status' => 'ok']);
    }
}
