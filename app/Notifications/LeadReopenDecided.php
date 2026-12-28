<?php

namespace App\Notifications;

use App\Models\LeadReopenRequest;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// Owner, 28 Dec 2026: the counselor hears the admin's answer on their
// request to reopen a closed lead (App\Support\LeadReopen). Approved opens
// the client; not approved opens "My reopen requests" with the admin's note.
class LeadReopenDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $requestId) {}

    private function request(): ?LeadReopenRequest
    {
        return LeadReopenRequest::with('lead')->find($this->requestId);
    }

    public function via($notifiable): array
    {
        $r = $this->request();

        return $r && in_array($r->state, ['approved', 'rejected'], true) ? ['database', FcmChannel::class] : [];
    }

    private function text(LeadReopenRequest $r): array
    {
        $who = ($r->lead?->name ?: 'Client') . ' (lead #' . $r->lead_id . ')';
        if ($r->state === 'approved') {
            return ['Lead reopened for you', "🔓 {$who} is open again on your list, with the old history."];
        }

        return ['Reopen not approved', "{$who} was not reopened for you." . ($r->review_note ? ' Admin: ' . $r->review_note : '')];
    }

    public function toArray($notifiable): array
    {
        $r = $this->request();
        [, $line] = $this->text($r);

        return [
            'type' => 'lead_reopen_decided',
            'message' => $line,
            'lead_id' => $r->lead_id,
            'state' => $r->state,
            'url' => $r->state === 'approved'
                ? route('matchmaker.clients.show', $r->lead_id)
                : route('matchmaker.reopen-requests'),
        ];
    }

    public function toFcm($notifiable): array
    {
        $r = $this->request();
        [$title, $line] = $this->text($r);

        return [
            'app' => 'nikah_counselor',
            'title' => $title,
            'body' => $line,
            'data' => ['type' => 'lead_reopen_decided', 'lead_id' => (string) $r->lead_id, 'state' => $r->state],
        ];
    }
}
