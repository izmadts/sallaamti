<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// Someone followed you, asked to follow you, or accepted your request
// (levels plan, Phase 2). The app opens the other member's profile, or the
// requests list for a request.
class FollowActivity extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param string $kind follow | request | accepted */
    public function __construct(public User $actor, public string $kind) {}

    public function via($notifiable): array
    {
        return \App\Support\SocialPush::channels(); // no push 11 pm to Fajr
    }

    private function text($notifiable = null): array
    {
        $n = $this->actor->name;
        if (\App\Support\SocialPush::lang($notifiable) === 'ur') {
            return match ($this->kind) {
                'request' => ['فالو کی درخواست', "$n آپ کو فالو کرنا چاہتے ہیں۔"],
                'accepted' => ['درخواست قبول ہو گئی', "$n نے آپ کی فالو کی درخواست قبول کر لی۔"],
                default => ['نیا فالوور', "$n نے آپ کو فالو کرنا شروع کیا۔"],
            };
        }

        return match ($this->kind) {
            'request' => ['Follow request', "$n wants to follow you."],
            'accepted' => ['Request accepted', "$n accepted your follow request."],
            default => ['New follower', "$n started following you."],
        };
    }

    private function url(): string
    {
        return $this->kind === 'request' ? route('profile.edit') . '#follow-requests' : route('members.show', $this->actor);
    }

    public function toWebPush($notifiable): WebPushMessage
    {
        [$title, $body] = $this->text($notifiable);

        return (new WebPushMessage)->title($title)->body($body)->url($this->url());
    }

    public function toFcm($notifiable): array
    {
        [$title, $body] = $this->text($notifiable);

        return [
            'title' => $title,
            'body' => $body,
            'data' => ['type' => 'member_' . $this->kind, 'user_id' => (string) $this->actor->id],
            'app' => 'sallaamti_app',
        ];
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'member_' . $this->kind,
            'message' => $this->text($notifiable)[1],
            'user_id' => $this->actor->id,
            'url' => $this->url(),
        ];
    }
}
