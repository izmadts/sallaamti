<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class DuaRequest extends Model
{
    protected $fillable = ['user_id', 'kind', 'body', 'is_anonymous', 'image', 'media', 'status', 'rejection_reason'];

    // general = a normal post, dua = a dua request, milestone = automatic
    // ("finished a course", "reached Level 10"). Levels plan, 5 Dec 2026.
    public const KINDS = ['general', 'dua'];

    // Members at this level or above post straight to the Wall; newer
    // members' posts are reviewed first (owner decision 7, 5 Dec 2026).
    public const AUTO_APPROVE_LEVEL = 3;

    public static function statusFor(\App\Models\User $user): string
    {
        try {
            $level = \App\Services\MemberJourney::for($user, 'ur')['level']['number'] ?? 1;
        } catch (\Throwable $e) {
            report($e);
            $level = 1;
        }

        return $level >= self::AUTO_APPROVE_LEVEL ? 'approved' : 'pending';
    }

    protected static function booted(): void
    {
        static::deleted(fn (DuaRequest $d) => \App\Support\WallModeration::forget('dua', $d->id));

        // Followers hear about a post the moment it goes live.
        static::saved(function (DuaRequest $d) {
            if ($d->status === 'approved' && ($d->wasRecentlyCreated || $d->wasChanged('status'))) {
                \App\Support\SocialPush::newPost($d);
            }
        });
    }

    protected $casts = [
        'is_anonymous' => 'boolean',
        'media' => 'array',
    ];

    // Images only — a dua request is a short prayer text, not a video post.
    // Mirrors CommunityPost::mediaItems()/setMediaAttribute() exactly; see
    // its comments for why photo/video (here: image) stay in sync with the
    // carousel's first item.
    public function mediaItems(): array
    {
        if (!empty($this->media)) {
            return $this->media;
        }

        if ($this->image) {
            return [['type' => 'image', 'path' => $this->image]];
        }

        return [];
    }

    public function setMediaAttribute(?array $items): void
    {
        $items = $items ?? [];
        $this->attributes['media'] = $items === [] ? null : json_encode($items);
        $this->attributes['image'] = $items[0]['path'] ?? null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reactions(): MorphMany
    {
        return $this->morphMany(Reaction::class, 'reactable');
    }

    public function reactedBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $this->reactions->contains('user_id', $user->id);
    }

    public function reactionTypeBy(?User $user): ?string
    {
        if (!$user) {
            return null;
        }

        return $this->reactions->firstWhere('user_id', $user->id)?->type;
    }

    public function savedPosts(): MorphMany
    {
        return $this->morphMany(SavedPost::class, 'saveable');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->visible()->topLevel()->with('replies.user')->latest();
    }

    // Unfiltered by top-level/reply — used only for a count() including
    // replies (see WallController's withCount('allComments as comments_count')).
    public function allComments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->visible();
    }

    public function savedBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $this->savedPosts->contains('user_id', $user->id);
    }
}
