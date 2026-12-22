<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class CommentReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Comment $comment, public User $commenter, public bool $mention = false) {}

    public function via($notifiable): array
    {
        return \App\Support\SocialPush::channels(); // no push 11 pm to Fajr
    }

    protected function subject(): string
    {
        return $this->comment->commentable instanceof \App\Models\DuaRequest ? 'dua' : 'post';
    }

    protected function verb(): string
    {
        if ($this->mention) {
            return 'mentioned you in a comment on a';
        }

        return $this->comment->parent_id ? 'replied to your comment on' : 'commented on your';
    }

    // The post or dua the comment is on: the app opens exactly that item
    // (owner, 22 Dec 2026), and the web link goes to its own page.
    protected function itemUrl(): string
    {
        $item = $this->comment->commentable;
        if ($item instanceof \App\Models\DuaRequest) {
            return route('wall.dua.show', $item);
        }

        return $item instanceof \App\Models\CommunityPost ? route('wall.post.show', $item) : route('wall.index');
    }

    public function toWebPush($notifiable): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->commenter->name . " {$this->verb()} {$this->subject()}")
            ->body(\Illuminate\Support\Str::limit($this->comment->body, 100))
            ->url($this->itemUrl());
    }

    public function toFcm($notifiable): array
    {
        return [
            'title' => $this->commenter->name . " {$this->verb()} {$this->subject()}",
            'body' => \Illuminate\Support\Str::limit($this->comment->body, 100),
            'data' => ['type' => 'wall_comment', 'comment_id' => (string) $this->comment->id, 'wall_type' => $this->subject(), 'wall_id' => (string) $this->comment->commentable_id],
            'app' => 'sallaamti_app',
        ];
    }

    public function toArray($notifiable): array
    {
        return [
            // Without this, the mobile app's in-app notification LIST (which
            // reads this database row, not the FCM push payload below) had
            // no `type` to resolve against — only `url` (route('wall.index'),
            // which matches none of notification_route_resolver.dart's url
            // substring checks) — so tapping it from the list fell through
            // to the resolver's final catch-all and opened the Nikah hub.
            'type' => 'wall_comment',
            'message' => $this->commenter->name . " {$this->verb()} {$this->subject()}: " . \Illuminate\Support\Str::limit($this->comment->body, 80),
            'comment_id' => $this->comment->id,
            'wall_type' => $this->subject(),
            'wall_id' => $this->comment->commentable_id,
            'url' => $this->itemUrl(),
        ];
    }
}
