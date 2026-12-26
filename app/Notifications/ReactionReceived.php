<?php

namespace App\Notifications;

use App\Models\DuaRequest;
use App\Models\Reaction;
use App\Models\User;
use App\Notifications\Messages\WebPushMessage;
use App\Support\SocialPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;

class ReactionReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Model $reactable, public User $reactor, public string $type, public int $others = 0) {}

    public function via($notifiable): array
    {
        return SocialPush::channels(); // no push 11 pm to Fajr
    }

    // "Ali" or "Ali and 12 others": reactions are gathered (SocialPush::reaction).
    protected function who(): string
    {
        return $this->reactor->name.($this->others > 0 ? " and {$this->others} ".($this->others === 1 ? 'other' : 'others') : '');
    }

    protected function label(): string
    {
        [$emoji, $label] = Reaction::TYPES[$this->type] ?? ['🤲', 'Ameen'];

        return "$emoji $label";
    }

    // wall_type stays dua/post so the app opens the right item; the words
    // always say "post" since 26 Dec 2026 (one kind of Wall post).
    protected function subject(): string
    {
        return $this->reactable instanceof DuaRequest ? 'dua' : 'post';
    }

    public function toWebPush($notifiable): WebPushMessage
    {
        return (new WebPushMessage)
            ->title("{$this->who()} reacted {$this->label()} to your post")
            ->body('Open Sallaamti to see it.')
            ->url($this->reactable instanceof DuaRequest ? route('wall.dua.show', $this->reactable) : route('wall.post.show', $this->reactable));
    }

    public function toFcm($notifiable): array
    {
        return [
            'title' => "{$this->who()} reacted {$this->label()} to your post",
            'body' => 'Open Sallaamti to see it.',
            'data' => ['type' => 'wall_reaction', 'reactable_type' => get_class($this->reactable), 'reactable_id' => (string) $this->reactable->id, 'wall_type' => $this->subject(), 'wall_id' => (string) $this->reactable->id],
            'app' => 'sallaamti_app',
        ];
    }

    public function toArray($notifiable): array
    {
        return [
            // See CommentReceived::toArray()'s own comment — same gap, same
            // fix: the in-app list reads this row, not the FCM payload, and
            // needs its own `type` to resolve correctly on tap.
            'type' => 'wall_reaction',
            'message' => "{$this->who()} reacted {$this->label()} to your post.",
            'reactable_type' => get_class($this->reactable),
            'reactable_id' => $this->reactable->id,
            'wall_type' => $this->subject(),
            'wall_id' => $this->reactable->id,
            'url' => $this->reactable instanceof DuaRequest ? route('wall.dua.show', $this->reactable) : route('wall.post.show', $this->reactable),
        ];
    }
}
