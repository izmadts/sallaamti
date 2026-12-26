<?php

namespace App\Support;

use App\Models\CommunityPost;
use App\Models\DuaRequest;
use App\Services\MemberSocial;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

// The merged "All" Wall feed (duas + community posts), shared by the web Wall
// and the app API. Server 5xx (O11, 29 Nov 2026): both used to load up to
// 300 duas + 300 posts WITH every reaction/save/author on each request just
// to show 10. Now only the sort columns of those 600 rows are read; the full
// models (and their relations) are loaded for the 10 on the page only.
class WallFeed
{
    /**
     * @return array{0: Collection, 1: int} [page items in feed order, total]
     */
    public static function mergedPage(int $page, int $perPage, array $duaWith, array $postWith, bool $excludeProposals = false, array $hideUserIds = []): array
    {
        $duaKeys = DuaRequest::where('status', 'approved')
            ->when($hideUserIds, fn ($q) => $q->whereNotIn('user_id', $hideUserIds))
            ->latest()->limit(300)
            ->get(['id', 'created_at'])
            ->map(fn ($d) => ['t' => 'd', 'id' => $d->id, 'pin' => 0, 'at' => $d->created_at?->getTimestamp() ?? 0]);

        $postQuery = CommunityPost::published();
        if ($excludeProposals) {
            $postQuery->whereJsonDoesntContain('tags', 'Proposal');
        }
        $postKeys = $postQuery
            ->orderByRaw('COALESCE(published_at, created_at) DESC')->limit(300)
            ->get(['id', 'created_at', 'published_at', 'is_pinned'])
            ->map(fn ($p) => ['t' => 'p', 'id' => $p->id, 'pin' => (int) (bool) $p->is_pinned, 'at' => ($p->published_at ?? $p->created_at)?->getTimestamp() ?? 0]);

        // Pinned posts first, then newest first — same order as before.
        $merged = $duaKeys->concat($postKeys)->sortBy([
            fn ($a, $b) => $b['pin'] <=> $a['pin'],
            fn ($a, $b) => $b['at'] <=> $a['at'],
        ])->values();

        $slice = $merged->forPage($page, $perPage)->values();
        $duaIds = $slice->where('t', 'd')->pluck('id')->all();
        $postIds = $slice->where('t', 'p')->pluck('id')->all();

        $duas = $duaIds ? DuaRequest::with($duaWith)->withCount('allComments as comments_count')->whereIn('id', $duaIds)->get()->keyBy('id') : collect();
        $posts = $postIds ? CommunityPost::with($postWith)->withCount('allComments as comments_count')->whereIn('id', $postIds)->get()->keyBy('id') : collect();

        $items = $slice->map(fn ($k) => $k['t'] === 'd' ? $duas->get($k['id']) : $posts->get($k['id']))->filter()->values();

        return [$items, $merged->count()];
    }

    /**
     * A filtered list of member posts: the Duas tab (kind dua) or the
     * Following tab (posts by people I follow, not anonymous ones), without
     * blocked or muted authors.
     */
    public static function memberPosts(string $tag, ?int $viewerId, array $with)
    {
        $q = DuaRequest::where('status', 'approved')->with($with)->withCount('allComments as comments_count');
        if ($tag === 'following') {
            $q->whereIn('user_id', $viewerId ? MemberSocial::followingIds($viewerId) : [])->where('is_anonymous', false);
        }
        // tag 'dua' (old Duas tab, kept for older app builds) = all member posts since 26 Dec 2026.
        if ($hide = MemberSocial::hiddenAuthorIds($viewerId)) {
            $q->whereNotIn('user_id', $hide);
        }

        return $q->orderByDesc('created_at');
    }

    // Tag chips for the Wall: every published post's tags, cached briefly
    // instead of reading the whole table on every feed request.
    public static function tags(): Collection
    {
        return Cache::remember('wall:tags', now()->addMinutes(10), fn () => CommunityPost::published()->pluck('tags')
            ->flatten()->filter()->unique()->values());
    }
}
