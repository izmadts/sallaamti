<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// Owner, 25 Dec 2026: "NC ko reminder bhi mily jald az jald apni lead final
// karny ka". One daily nudge per counselor (leads:remind-counselors) with
// what is waiting on them. In-app + push only: no email, so the daily run
// stays clear of the Gmail sending cap.
class CounselorLeadsReminder extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array{due:int,new:int,last_chance:int,rejected:int} $counts */
    public function __construct(public array $counts) {}

    public function via($notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    public function lines(): array
    {
        $c = $this->counts;
        $lines = [];
        if ($c['due'] > 0) {
            $lines[] = "📞 {$c['due']} call(s) due today";
        }
        if ($c['new'] > 0) {
            $lines[] = "🆕 {$c['new']} new lead(s) not called yet";
        }
        if ($c['last_chance'] > 0) {
            $lines[] = "⚠️ {$c['last_chance']} lead(s) on their last follow-up";
        }
        if ($c['rejected'] > 0) {
            $lines[] = "❌ {$c['rejected']} close request(s) not approved: call again";
        }

        return $lines;
    }

    public function toArray($notifiable): array
    {
        return [
            'message' => 'Finish your leads soon: ' . implode(' · ', $this->lines()) . '.',
            'url' => route('matchmaker.clients.index', ['due' => 1]),
            'counts' => $this->counts,
        ];
    }

    public function toFcm($notifiable): array
    {
        return [
            'app' => 'nikah_counselor',
            'title' => 'Finish your leads soon',
            'body' => implode(' · ', $this->lines()),
            'data' => ['type' => 'leads_reminder'],
        ];
    }
}
