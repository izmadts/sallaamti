<?php

namespace App\Notifications;

use App\Models\CounselorChangeRequest;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// A member asked to leave the counselor the office gave them (25 Dec 2026).
// To the admins (to decide) and to that counselor (so they know).
class CounselorChangeRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $requestId, public bool $forCounselor = false) {}

    private function request(): ?CounselorChangeRequest
    {
        return CounselorChangeRequest::with(['lead', 'member', 'toCounselor'])->find($this->requestId);
    }

    public function via($notifiable): array
    {
        if (! $this->request()) {
            return [];
        }

        return $this->forCounselor ? ['database', FcmChannel::class] : ['database'];
    }

    private function line(): string
    {
        $r = $this->request();
        $member = $r->member?->name ?? 'A member';
        $to = $r->toCounselor?->name;

        if ($this->forCounselor) {
            return "{$member} asked the office for another counselor. The lead stays with you unless the admin approves it.";
        }

        return $to
            ? "{$member} wants to move from their counselor to {$to}. Please approve or reject."
            : "{$member} wants to leave their counselor and go back to self-service. Please approve or reject.";
    }

    public function toArray($notifiable): array
    {
        $r = $this->request();

        return [
            'type' => $this->forCounselor ? 'counselor_change_requested_nc' : 'counselor_change_requested',
            'message' => $this->line(),
            'lead_id' => $r->lead_id,
            'url' => $this->forCounselor ? null : route('admin.leads.counselor-changes.index'),
        ];
    }

    public function toFcm($notifiable): array
    {
        return [
            'app' => 'nikah_counselor',
            'title' => 'Client asked for another counselor',
            'body' => $this->line(),
            'data' => ['type' => 'counselor_change_requested_nc', 'lead_id' => (string) $this->request()->lead_id],
        ];
    }
}
