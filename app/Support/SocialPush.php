<?php

namespace App\Support;

use App\Models\Comment;
use App\Models\DuaRequest;
use App\Models\Reaction;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\CommentReceived;
use App\Notifications\NewPostFromFollowed;
use App\Notifications\ReactionReceived;
use App\Services\MemberSocial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Wall and follow notifications (levels plan, owner 5 Dec 2026):
 *  - no push from 11 pm until Fajr (the notification is still saved, so it
 *    shows in the bell list in the morning);
 *  - reactions are gathered: one push per post per hour, "Ali and 12 others";
 *  - @mentions in comments;
 *  - followers hear about a new post.
 */
class SocialPush
{
    public const QUIET_FROM = '23:00';
    public const QUIET_UNTIL = '05:30'; // around Fajr in Pakistan

    /** The language for a member's push: their app language, else Urdu. */
    public static function lang($user): string
    {
        return ($user->app_locale ?? null) === 'en' ? 'en' : 'ur';
    }

    public static function quiet(?Carbon $at = null): bool
    {
        $t = ($at ?? Carbon::now('Asia/Karachi'))->copy()->setTimezone('Asia/Karachi')->format('H:i');

        return $t >= self::QUIET_FROM || $t < self::QUIET_UNTIL;
    }

    /** Channels for a social notification: no push in the quiet hours. */
    public static function channels(): array
    {
        return self::quiet() ? ['database'] : ['database', 'webpush', FcmChannel::class];
    }

    private static function send($to, $notification): void
    {
        try {
            $to->notify($notification);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** A new reaction: at most one notification per post per hour. */
    public static function reaction(Model $item, ?User $author, User $reactor, string $type): void
    {
        if (! $author || $author->id === $reactor->id || MemberSocial::hasBlock($author->id, $reactor->id)) {
            return;
        }
        if (! Cache::add('wall-react-push:' . class_basename($item) . ':' . $item->id, 1, now()->addHour())) {
            return;
        }
        $others = max(0, Reaction::where('reactable_type', get_class($item))->where('reactable_id', $item->id)
            ->where('user_id', '!=', $author->id)->count() - 1);
        self::send($author, new ReactionReceived($item, $reactor, $type, $others));
    }

    /**
     * A new comment: the post's author, the parent comment's author, and
     * anyone in the thread named with @Name.
     */
    public static function comment(Comment $comment, Model $item, ?Comment $parent, User $actor): void
    {
        $postAuthor = $item instanceof DuaRequest ? $item->user : $item->author;
        $done = [$actor->id => true];
        foreach (collect([$postAuthor, $parent?->user])->filter() as $r) {
            if (isset($done[$r->id]) || MemberSocial::hasBlock($r->id, $actor->id)) {
                continue;
            }
            $done[$r->id] = true;
            self::send($r, new CommentReceived($comment, $actor));
        }

        if (! str_contains($comment->body, '@')) {
            return;
        }
        $threadIds = Comment::where('commentable_type', get_class($item))->where('commentable_id', $item->id)->pluck('user_id')
            ->push($postAuthor?->id)->filter()->unique()->all();
        foreach (User::whereIn('id', $threadIds)->get() as $u) {
            if (isset($done[$u->id]) || ! $u->name || mb_stripos($comment->body, '@' . $u->name) === false || MemberSocial::hasBlock($u->id, $actor->id)) {
                continue;
            }
            $done[$u->id] = true;
            self::send($u, new CommentReceived($comment, $actor, mention: true));
        }
    }

    /** A member's post went live: tell their followers (not for anonymous posts). */
    public static function newPost(DuaRequest $post): void
    {
        if ($post->is_anonymous || ! $post->user || ! MemberSocial::ready()) {
            return;
        }
        $ids = DB::table('member_follows')->where('followed_id', $post->user_id)->where('status', 'accepted')->pluck('follower_id');
        $muted = DB::table('member_blocks')->where('target_id', $post->user_id)->pluck('user_id')->all();
        $followers = User::whereIn('id', $ids)->whereNotIn('id', $muted)->where('is_active', true)->get();
        if ($followers->isNotEmpty()) {
            try {
                Notification::send($followers, new NewPostFromFollowed($post));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
