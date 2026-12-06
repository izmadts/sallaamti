<?php

namespace App\Notifications;

use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// "Today's tasks are waiting" (owner, 6 Dec 2026): sent at the time the
// member did their tasks last time, while today's are not finished.
class DailyTasksReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $done, public int $total, public int $streak, public ?int $starsToNext, public ?int $nextLevel) {}

    public function via($notifiable): array
    {
        return \App\Support\SocialPush::channels(); // never 11 pm to Fajr
    }

    private function text($notifiable = null): array
    {
        if (\App\Support\SocialPush::lang($notifiable) === 'en') {
            $title = $this->streak > 0 ? "🔥 {$this->streak}-day streak: keep it going today" : "⭐ Today's tasks are waiting for you";
            $body = "Today's tasks: {$this->done}/{$this->total} done.";
            if ($this->starsToNext !== null && $this->nextLevel !== null) {
                $body .= " Only {$this->starsToNext} stars to Level {$this->nextLevel}.";
            }

            return [$title, $body];
        }
        $title = $this->streak > 0
            ? "🔥 {$this->streak} دن کا سلسلہ، آج ٹوٹنے نہ دیں"
            : '⭐ آج کے کام آپ کا انتظار کر رہے ہیں';
        $body = "آج کے کام {$this->done}/{$this->total} مکمل۔";
        if ($this->starsToNext !== null && $this->nextLevel !== null) {
            $body .= " لیول {$this->nextLevel} تک صرف {$this->starsToNext} ستارے باقی۔";
        }

        return [$title, $body];
    }

    public function toWebPush($notifiable): WebPushMessage
    {
        [$t, $b] = $this->text($notifiable);

        return (new WebPushMessage)->title($t)->body($b)->url(route('dashboard'));
    }

    public function toFcm($notifiable): array
    {
        [$t, $b] = $this->text($notifiable);

        return ['title' => $t, 'body' => $b, 'data' => ['type' => 'daily_tasks_reminder'], 'app' => 'sallaamti_app'];
    }

    public function toArray($notifiable): array
    {
        [$t, $b] = $this->text($notifiable);

        return ['type' => 'daily_tasks_reminder', 'message' => "$t · $b", 'url' => route('dashboard')];
    }
}
