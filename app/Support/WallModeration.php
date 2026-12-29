<?php

namespace App\Support;

use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\DuaRequest;
use App\Models\User;
use App\Models\WallReport;
use App\Services\MemberJourney;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

// Wall safety (owner, 29 Dec 2026, W1 + W2):
// - a member reports a post or a comment with a reason, once per item;
//   3 different members' reports hide a member's post or any comment until
//   the admin looks (Admin > Wall > Reports). Admin posts are never hidden
//   automatically; their reports wait for the admin.
// - a comment with a link or a phone number from a member below Level 3
//   waits for the admin (pending) instead of going live (Admin > Wall > Comments).
// - the admin can stop a member posting and commenting for some days.
class WallModeration
{
    public const AUTO_HIDE_REPORTS = 3;

    public const TRUSTED_LEVEL = 3;

    // key => English label; the label is translated with __('db.' . label).
    public const REASONS = [
        'indecent' => 'Indecent or immoral',
        'abuse' => 'Abuse or insults',
        'fraud' => 'Fraud or asking for money',
        'spam' => 'Spam or advertising',
        'wrong_deen' => 'Wrong religious information',
        'other' => 'Something else',
    ];

    public static function reasons(): array
    {
        return collect(self::REASONS)->map(fn ($label, $key) => ['value' => $key, 'label' => __('db.' . $label)])->values()->all();
    }

    /** The reported thing, or null when it is gone or not public. */
    public static function item(string $type, int $id): ?Model
    {
        return match ($type) {
            'dua' => DuaRequest::where('status', 'approved')->find($id),
            'post' => CommunityPost::where('status', 'published')->find($id),
            'comment' => Comment::where('status', 'visible')->find($id),
            default => null,
        };
    }

    /**
     * @return array{hidden: bool, already: bool}
     */
    public static function report(User $reporter, string $type, int $id, string $reason, ?string $note = null): array
    {
        $item = self::item($type, $id);
        if (! $item) {
            throw ValidationException::withMessages(['item' => __('db.This post or comment is no longer on the Wall.')]);
        }
        if (! array_key_exists($reason, self::REASONS)) {
            throw ValidationException::withMessages(['reason' => __('db.Choose why you are reporting it.')]);
        }
        $rawAuthor = $type === 'post' ? $item->author_id : $item->user_id;
        $authorId = $rawAuthor ? (int) $rawAuthor : null;
        if ($authorId && $authorId === (int) $reporter->id) {
            throw ValidationException::withMessages(['item' => __('db.You cannot report your own post or comment.')]);
        }

        $report = WallReport::firstOrCreate(
            ['reporter_id' => $reporter->id, 'item_type' => $type, 'item_id' => $id],
            ['author_id' => $authorId, 'reason' => $reason, 'note' => filled($note) ? mb_substr(trim($note), 0, 500) : null, 'status' => 'open'],
        );
        $already = ! $report->wasRecentlyCreated;

        $hidden = false;
        if (! $already && $type !== 'post'
            && WallReport::where('item_type', $type)->where('item_id', $id)->where('status', 'open')->count() >= self::AUTO_HIDE_REPORTS) {
            $hidden = self::hide($type, $item);
        }
        if (! $already) {
            AdminBadges::flush();
        }

        return ['hidden' => $hidden, 'already' => $already];
    }

    private static function hide(string $type, Model $item): bool
    {
        if ($type === 'dua') {
            $item->forceFill(['status' => 'hidden', 'rejection_reason' => 'Hidden after ' . self::AUTO_HIDE_REPORTS . ' reports: waiting for the admin.'])->save();

            return true;
        }
        if ($type === 'comment') {
            $item->forceFill(['status' => 'hidden'])->save();

            return true;
        }

        return false;
    }

    // The admin decided: 'removed' takes the item off the Wall, 'kept'
    // puts it back. Every open report on it is closed with that decision.
    public static function resolve(string $type, int $id, string $decision, User $admin): void
    {
        $item = match ($type) {
            'dua' => DuaRequest::find($id),
            'post' => CommunityPost::find($id),
            'comment' => Comment::find($id),
            default => null,
        };

        if ($item && $decision === 'removed') {
            match ($type) {
                'dua' => $item->forceFill(['status' => 'hidden', 'rejection_reason' => 'Removed by the admin after reports.'])->save(),
                'comment' => $item->forceFill(['status' => 'hidden'])->save(),
                // An admin post is the admin's own content: unpublish, never delete.
                'post' => $item->forceFill(['status' => 'draft'])->save(),
            };
        }
        if ($item && $decision === 'kept') {
            if ($type === 'dua' && $item->status === 'hidden') {
                $item->forceFill(['status' => 'approved', 'rejection_reason' => null])->save();
            }
            if ($type === 'comment' && $item->status === 'hidden') {
                $item->forceFill(['status' => 'visible'])->save();
            }
        }

        WallReport::where('item_type', $type)->where('item_id', $id)->where('status', 'open')
            ->update(['status' => $decision, 'handled_by' => $admin->id, 'handled_at' => now()]);
        AdminBadges::flush();
    }

    public static function forget(string $type, int $id): void
    {
        rescue(fn () => WallReport::where('item_type', $type)->where('item_id', $id)->delete(), null, false);
    }

    /** Stopped from posting / commenting by the admin? Throws a readable error. */
    public static function ensureMayPost(User $user): void
    {
        if ($user->wall_blocked_until && $user->wall_blocked_until->isFuture()) {
            throw ValidationException::withMessages(['body' => __('db.You cannot post on the Wall until :date.', ['date' => $user->wall_blocked_until->format('d M Y')])]);
        }
    }

    public static function hasContactDetails(string $text): bool
    {
        // A link (http, www., a domain) or a phone number (7+ digits, spaces / dashes allowed).
        return preg_match('~(https?://|www\.|\b[a-z0-9-]+\.(com|pk|net|org|io|me|link|ly|info|biz|co)\b|wa\.me|t\.me)~i', $text) === 1
            || preg_match('~(?:\+?\d[\s\-().]*){7,}~', $text) === 1;
    }

    // visible, or pending for the admin: a newer member's comment with a link
    // or a phone number. Staff and Level 3+ members are trusted.
    public static function commentStatus(User $user, string $body): string
    {
        if ($user->hasRole('admin') || $user->can('wall.manage') || MemberJourney::shownLevel($user) >= self::TRUSTED_LEVEL) {
            return 'visible';
        }

        return self::hasContactDetails($body) ? 'pending' : 'visible';
    }

    // A live comment edited to add a link / phone (by a newer member) goes
    // back to the admin. Returns the extra fields for the update.
    public static function statusAfterEdit(Comment $comment, User $user, string $body): array
    {
        return $comment->status === 'visible' && self::commentStatus($user, $body) === 'pending'
            ? ['status' => 'pending']
            : [];
    }

    public static function openReportsCount(): int
    {
        return (int) rescue(fn () => WallReport::where('status', 'open')->select('item_type', 'item_id')->distinct()->get()->count(), 0, false);
    }
}
