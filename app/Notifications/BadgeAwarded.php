<?php

namespace App\Notifications;

use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// A badge from the Sallaamti administration, or an antique donor badge
// (levels plan). Never mentions an amount.
class BadgeAwarded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $titleUr, public string $titleEn, public string $kind) {}

    public function via($notifiable): array
    {
        return \App\Support\SocialPush::channels(); // no push 11 pm to Fajr
    }

    private function text($notifiable = null): array
    {
        if (\App\Support\SocialPush::lang($notifiable) === 'ur') {
            return $this->kind === 'admin'
                ? ['مبارک ہو! سلامتی کی طرف سے اعزاز', "سلامتی کی انتظامیہ نے آپ کو «{$this->titleUr}» کا اعزاز دیا ہے۔"]
                : ['جزاک اللہ خیراً!', "سلامتی کی مدد پر آپ کو «{$this->titleUr}» کا اعزاز ملا ہے۔"];
        }

        return $this->kind === 'admin'
            ? ['Mubarak! A badge from Sallaamti', "The Sallaamti administration gave you the «{$this->titleEn}» badge."]
            : ['JazakAllah Khair!', "You have earned the «{$this->titleEn}» badge for your support of Sallaamti."];
    }

    public function toWebPush($notifiable): WebPushMessage
    {
        [$t, $b] = $this->text($notifiable);

        return (new WebPushMessage)->title($t)->body($b)->url(route('members.show', $notifiable));
    }

    public function toFcm($notifiable): array
    {
        [$t, $b] = $this->text($notifiable);

        return ['title' => $t, 'body' => $b, 'data' => ['type' => 'badge_awarded', 'user_id' => (string) $notifiable->id], 'app' => 'sallaamti_app'];
    }

    public function toArray($notifiable): array
    {
        return ['type' => 'badge_awarded', 'message' => $this->text($notifiable)[1], 'title_ur' => $this->titleUr, 'user_id' => $notifiable->id, 'url' => route('members.show', $notifiable)];
    }
}
