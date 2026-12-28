<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

// Owner, 28 Dec 2026: an NC Online with nothing happening for a while hears
// it first; App\Support\NcPresence::sweep() switches them Offline a few
// minutes later. Push only (no inbox row): it is about this very minute.
// Not queued, so it goes out before the next sweep can switch them off.
class NcInactivityReminder extends Notification
{
    use Queueable;

    public function __construct(public int $minutes = 5) {}

    public function via($notifiable): array
    {
        return [FcmChannel::class];
    }

    public function toFcm($notifiable): array
    {
        return [
            'app' => 'nikah_counselor',
            'title' => __('db.Are you still working?'),
            'body' => __('db.Nothing has happened in the app for a while. Open it, or you go Offline in :minutes minutes.', ['minutes' => $this->minutes]),
            'data' => ['type' => 'nc_inactivity'],
        ];
    }
}
