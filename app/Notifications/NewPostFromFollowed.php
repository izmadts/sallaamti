<?php

namespace App\Notifications;

use App\Models\DuaRequest;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

// Someone you follow posted on the Wall (levels plan, Phase 2).
class NewPostFromFollowed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public DuaRequest $post) {}

    public function via($notifiable): array
    {
        return \App\Support\SocialPush::channels(); // no push 11 pm to Fajr
    }

    private function title($notifiable = null): string
    {
        $name = $this->post->user?->name ?? '';

        return \App\Support\SocialPush::lang($notifiable) === 'ur'
            ? "$name نے وال پر پوسٹ کی"
            : "$name posted on the Wall";
    }

    public function toWebPush($notifiable): WebPushMessage
    {
        return (new WebPushMessage)->title($this->title($notifiable))->body(Str::limit($this->post->body, 100))->url(route('wall.dua.show', $this->post));
    }

    public function toFcm($notifiable): array
    {
        return [
            'title' => $this->title($notifiable),
            'body' => Str::limit($this->post->body, 100),
            'data' => ['type' => 'wall_following_post', 'dua_id' => (string) $this->post->id],
            'app' => 'sallaamti_app',
        ];
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'wall_following_post',
            'message' => $this->title($notifiable) . ': ' . Str::limit($this->post->body, 80),
            'dua_id' => $this->post->id,
            'url' => route('wall.dua.show', $this->post),
        ];
    }
}
