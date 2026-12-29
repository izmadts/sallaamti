<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// Owner, 29 Dec 2026: a lead is New for 24 hours. When one of a counselor's
// New leads passes 24 hours with no call, they hear about it once
// (leads:late-alerts, hourly). In-app + push only, no email.
class CounselorLeadsLate extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, string> $names */
    public function __construct(public int $count, public array $names = []) {}

    public function via($notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    private function body(): string
    {
        $who = $this->names ? ' (' . implode(', ', array_slice($this->names, 0, 3)) . ($this->count > 3 ? ' …' : '') . ')' : '';

        return "🔴 {$this->count} new lead(s) waited 24 hours with no call{$who}. Call them now.";
    }

    public function toArray($notifiable): array
    {
        return [
            'message' => $this->body(),
            'url' => route('matchmaker.clients.index', ['status' => ['late']]),
            'count' => $this->count,
        ];
    }

    public function toFcm($notifiable): array
    {
        return [
            'app' => 'nikah_counselor',
            'title' => 'Late: no contact for 24 hours',
            'body' => $this->body(),
            'data' => ['type' => 'leads_reminder'],
        ];
    }
}
