<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\DuaRequest;
use App\Models\User;
use App\Notifications\FollowActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Public profile, follow, privacy, block and mute (levels plan, Phase 2,
 * owner 5 Dec 2026).
 *
 * Rules from the plan: Nikah and counseling are never shown on a profile;
 * worship counts (Fajr, namaz) are never public; a woman's profile is for
 * followers only and her photo is hidden unless she changes it; donation
 * amounts are never shown.
 */
class MemberSocial
{
    public const VISIBILITY = ['everyone', 'followers', 'nobody'];
    public const FOLLOW_POLICY = ['everyone', 'approval'];

    /** Settings with the gender defaults filled in. */
    public static function privacy(User $u): array
    {
        $woman = $u->gender === 'female';

        return [
            'profile_visibility' => $u->profile_visibility ?: ($woman ? 'followers' : 'everyone'),
            'photo_visibility' => $u->photo_visibility ?: ($woman ? 'nobody' : 'everyone'),
            'follow_policy' => $u->follow_policy ?: ($woman ? 'approval' : 'everyone'),
            'show_achievements' => $u->show_achievements ?? true,
            'show_donor_badges' => (bool) ($u->show_donor_badges ?? false),
            'share_milestones' => (bool) ($u->share_milestones ?? true),
            'bio' => $u->public_bio,
        ];
    }

    public static function ready(): bool
    {
        return Schema::hasTable('member_follows') && Schema::hasTable('member_blocks');
    }

    public static function followStatus(?User $viewer, User $target): string
    {
        if (! $viewer || $viewer->id === $target->id || ! self::ready()) {
            return 'none';
        }

        return DB::table('member_follows')->where('follower_id', $viewer->id)->where('followed_id', $target->id)->value('status') ?? 'none';
    }

    public static function isFollowing(?User $viewer, User $target): bool
    {
        return self::followStatus($viewer, $target) === 'accepted';
    }

    public static function hasBlock(int $userId, int $targetId, string $kind = 'block'): bool
    {
        return self::ready() && DB::table('member_blocks')->where('user_id', $userId)->where('target_id', $targetId)->where('kind', $kind)->exists();
    }

    /** Either one blocked the other. */
    public static function blockedBetween(?User $a, User $b): bool
    {
        return $a && (self::hasBlock($a->id, $b->id) || self::hasBlock($b->id, $a->id));
    }

    /** Authors to leave out of this member's Wall: blocked, muted, or who blocked them. */
    public static function hiddenAuthorIds(?int $viewerId): array
    {
        if (! $viewerId || ! self::ready()) {
            return [];
        }
        $mine = DB::table('member_blocks')->where('user_id', $viewerId)->pluck('target_id');
        $theirs = DB::table('member_blocks')->where('target_id', $viewerId)->where('kind', 'block')->pluck('user_id');

        return $mine->concat($theirs)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return array<int> people this member follows (accepted). */
    public static function followingIds(int $viewerId): array
    {
        if (! self::ready()) {
            return [];
        }

        return DB::table('member_follows')->where('follower_id', $viewerId)->where('status', 'accepted')->pluck('followed_id')->map(fn ($id) => (int) $id)->all();
    }

    private static function allows(string $setting, ?User $viewer, User $target): bool
    {
        if ($viewer && $viewer->id === $target->id) {
            return true;
        }

        return match ($setting) {
            'everyone' => true,
            'followers' => self::isFollowing($viewer, $target),
            default => false,
        };
    }

    public static function canSeeProfile(?User $viewer, User $target): bool
    {
        return ! self::blockedBetween($viewer, $target) && self::allows(self::privacy($target)['profile_visibility'], $viewer, $target);
    }

    public static function canSeePhoto(?User $viewer, User $target): bool
    {
        return ! self::blockedBetween($viewer, $target) && self::allows(self::privacy($target)['photo_visibility'], $viewer, $target);
    }

    /**
     * The level shown on a member's picture (owner, 9 Dec 2026), or null when
     * they hide their achievements. Read from users.journey_level, so it costs
     * no queries in a feed.
     */
    public static function levelFor(?User $viewer, User $target): ?int
    {
        if (! ($viewer && $viewer->id === $target->id) && ! self::privacy($target)['show_achievements']) {
            return null;
        }

        return MemberJourney::shownLevel($target);
    }

    /** The picture other members see: the real one, or initials when hidden. */
    public static function avatarFor(?User $viewer, User $target, bool $api = true): string
    {
        // The photo route needs a login, so a visitor gets the initials.
        if ($viewer && self::canSeePhoto($viewer, $target)) {
            return $api ? $target->apiAvatarUrl() : $target->avatarUrl();
        }

        return 'https://ui-avatars.com/api/?name=' . urlencode($target->name) . '&background=0D8ABC&color=fff';
    }

    // ---- actions -----------------------------------------------------------

    /** @return string the new status: accepted | pending */
    public static function follow(User $viewer, User $target): string
    {
        abort_if($viewer->id === $target->id, 422, 'You cannot follow yourself.');
        abort_if(self::blockedBetween($viewer, $target), 403);

        $current = self::followStatus($viewer, $target);
        if ($current !== 'none') {
            return $current;
        }
        $status = self::privacy($target)['follow_policy'] === 'approval' ? 'pending' : 'accepted';
        DB::table('member_follows')->insertOrIgnore([
            'follower_id' => $viewer->id, 'followed_id' => $target->id, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        self::notify($target, new FollowActivity($viewer, $status === 'pending' ? 'request' : 'follow'));

        return $status;
    }

    public static function unfollow(User $viewer, User $target): void
    {
        DB::table('member_follows')->where('follower_id', $viewer->id)->where('followed_id', $target->id)->delete();
    }

    /** The followed member answers a request; also used to remove a follower. */
    public static function answerRequest(User $owner, User $follower, bool $accept): void
    {
        $q = DB::table('member_follows')->where('follower_id', $follower->id)->where('followed_id', $owner->id);
        if (! $accept) {
            $q->delete();

            return;
        }
        if ($q->where('status', 'pending')->update(['status' => 'accepted', 'updated_at' => now()])) {
            self::notify($follower, new FollowActivity($owner, 'accepted'));
        }
    }

    /** Toggle; blocking also ends follows both ways. @return bool now on */
    public static function toggle(User $viewer, User $target, string $kind): bool
    {
        abort_unless(in_array($kind, ['block', 'mute'], true), 422);
        abort_if($viewer->id === $target->id, 422);

        $q = DB::table('member_blocks')->where('user_id', $viewer->id)->where('target_id', $target->id)->where('kind', $kind);
        if ($q->exists()) {
            $q->delete();

            return false;
        }
        DB::table('member_blocks')->insert(['user_id' => $viewer->id, 'target_id' => $target->id, 'kind' => $kind, 'created_at' => now()]);
        if ($kind === 'block') {
            DB::table('member_follows')->where(fn ($w) => $w->where('follower_id', $viewer->id)->where('followed_id', $target->id))
                ->orWhere(fn ($w) => $w->where('follower_id', $target->id)->where('followed_id', $viewer->id))->delete();
        }

        return true;
    }

    private static function notify(User $to, $notification): void
    {
        try {
            $to->notify($notification);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ---- what a profile shows ---------------------------------------------

    public static function counts(User $u): array
    {
        if (! self::ready()) {
            return ['followers' => 0, 'following' => 0];
        }

        return [
            'followers' => DB::table('member_follows')->where('followed_id', $u->id)->where('status', 'accepted')->count(),
            'following' => DB::table('member_follows')->where('follower_id', $u->id)->where('status', 'accepted')->count(),
        ];
    }

    /** "Urdu · English" titles: the viewer's side, else the other side. */
    public static function titleFor(string $title, string $lang): string
    {
        if (! str_contains($title, '·')) {
            return trim($title);
        }
        $parts = array_map('trim', explode('·', $title, 2));
        $pick = $parts[$lang === 'en' ? 1 : 0] ?? '';

        return $pick !== '' ? $pick : ($parts[0] !== '' ? $parts[0] : ($parts[1] ?? ''));
    }

    /** A member in a list (followers, requests). */
    public static function card(User $u, ?User $viewer, bool $api = true): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'avatar' => self::avatarFor($viewer, $u, $api), 'level' => self::levelFor($viewer, $u)];
    }

    /**
     * The public profile as `$viewer` may see it. Never includes Nikah,
     * counseling, worship challenges or donation amounts.
     */
    public static function profile(User $target, ?User $viewer, string $lang = 'ur', bool $api = true): array
    {
        abort_if(! $target->is_active || $target->deactivated_at, 404);
        abort_if($viewer && self::hasBlock($target->id, $viewer->id), 404); // they blocked you

        $isMe = $viewer && $viewer->id === $target->id;
        $privacy = self::privacy($target);
        $canSee = self::canSeeProfile($viewer, $target);
        $status = self::followStatus($viewer, $target);

        $out = [
            'id' => $target->id,
            'name' => $target->name,
            'avatar' => self::avatarFor($viewer, $target, $api),
            'is_me' => $isMe,
            'can_view' => $canSee,
            'follow_status' => $status,
            'follow_needs_approval' => $privacy['follow_policy'] === 'approval',
            'is_blocked' => $viewer ? self::hasBlock($viewer->id, $target->id) : false,
            'is_muted' => $viewer ? self::hasBlock($viewer->id, $target->id, 'mute') : false,
            'counts' => self::counts($target),
            'member_since' => $target->created_at?->toDateString(),
        ];
        if (! $canSee) {
            return $out + ['city' => null, 'bio' => null, 'level' => null, 'admin_badges' => [], 'donor_badges' => [], 'certificates' => [], 'badges' => [], 'modules' => [], 'posts' => []];
        }

        // Cached for 5 minutes, like the dashboard (the profile took ~10 s).
        $journey = MemberJourney::cachedFor($target, $lang) ?? MemberJourney::for($target, $lang);
        $showAch = $isMe || $privacy['show_achievements'];

        $certificates = $showAch
            ? Certificate::where('user_id', $target->id)->where('status', 'approved')->latest('issued_at')->limit(30)->get()
                ->map(fn (Certificate $c) => [
                    'id' => $c->id,
                    // "Urdu · English" titles: the viewer's language.
                    'title' => self::titleFor((string) $c->title, $lang) ?: self::titleFor((string) ($c->course?->title ?? ''), $lang) ?: ($lang === 'en' ? 'Certificate' : 'سرٹیفکیٹ'),
                    'number' => $c->certificate_number,
                    'issued_at' => $c->issued_at?->toDateString(),
                    'verify_url' => url('/verify-certificate/' . $c->certificate_number),
                ])->values()->all()
            : [];

        $badges = $showAch
            ? array_values(array_map(fn ($b) => ['code' => $b['code'], 'title' => $b['title_ur']],
                array_filter($journey['badges'], fn ($b) => $b['earned'] && ! $b['private'] && $b['code'] !== 'nikah_verified')))
            : [];

        // Only the modules the plan allows; challenges only if a learning or
        // service challenge was joined, so a Fajr challenge is not revealed.
        $allowed = ['quran', 'skills', 'challenges', 'volunteer', 'wall'];
        $nonWorshipChallenge = Schema::hasTable('challenge_participants') && DB::table('challenge_participants')
            ->join('challenges', 'challenges.id', '=', 'challenge_participants.challenge_id')
            ->where('challenge_participants.user_id', $target->id)->where('challenges.is_worship', false)->exists();
        $modules = array_values(array_map(fn ($m) => ['key' => $m['key'], 'label' => $m['label_ur']],
            array_filter($journey['modules'], fn ($m) => in_array($m['key'], $allowed, true) && $m['joined']
                && ($m['key'] !== 'challenges' || $nonWorshipChallenge))));

        $posts = DuaRequest::where('user_id', $target->id)->where('status', 'approved')->where('is_anonymous', false)
            ->withCount('reactions', 'allComments as comments_count')->latest()->limit(10)->get()
            ->map(fn (DuaRequest $d) => [
                'type' => 'dua',
                'id' => $d->id,
                'body' => $d->body,
                'photo_url' => $d->image ? Storage::disk('public')->url($d->image) : null,
                'reactions_count' => (int) $d->reactions_count,
                'comments_count' => (int) $d->comments_count,
                'created_at' => $d->created_at,
                'share_url' => route('wall.dua.show', $d),
            ])->values()->all();

        $level = $showAch ? array_intersect_key($journey['level'], array_flip(['number', 'max', 'tier', 'tier_key', 'tier_color', 'name_ur', 'name_en'])) : null;

        $special = Badges::forUser($target, $lang);

        return array_merge($out, [
            'admin_badges' => $special['admin'],
            'donor_badges' => ($isMe || $privacy['show_donor_badges']) ? $special['donor'] : [],
            'city' => $target->city ?: null,
            'bio' => $target->public_bio ?: null,
            'level' => $level,
            'certificates' => $certificates,
            'badges' => $badges,
            'modules' => $modules,
            'posts' => $posts,
        ]);
    }
}
