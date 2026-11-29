<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\DuaRequest;
use App\Models\Reaction;
use App\Models\SavedPost;
use App\Notifications\CommentReceived;
use App\Notifications\ReactionReceived;
use App\Services\ImageOptimizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// The mobile-app side of WallController (public web feed). Same merged
// DuaRequest + CommunityPost feed, reactions, comments, and saves — just
// JSON instead of Blade partials, and {type}/{id} pairs instead of two
// parallel route sets per action (dua vs post) like the web version has.
class WallController extends Controller
{
    private function findItem(string $type, int $id): Model
    {
        return match ($type) {
            'dua' => DuaRequest::where('status', 'approved')->findOrFail($id),
            'post' => CommunityPost::published()->findOrFail($id),
            default => abort(404),
        };
    }

    private function itemPayload(Model $item, ?int $userId): array
    {
        $isDua = $item instanceof DuaRequest;
        $author = $isDua ? $item->user : $item->author;
        $hideAuthor = $isDua && $item->is_anonymous;

        $reactionCounts = array_fill_keys(array_keys(Reaction::TYPES), 0);
        foreach ($item->reactions as $reaction) {
            if (array_key_exists($reaction->type, $reactionCounts)) {
                $reactionCounts[$reaction->type]++;
            }
        }
        $myReaction = $userId ? $item->reactions->firstWhere('user_id', $userId)?->type : null;
        $isSaved = $userId ? $item->savedPosts->contains('user_id', $userId) : false;

        return [
            'type' => $isDua ? 'dua' : 'post',
            'id' => $item->id,
            'author' => ($hideAuthor || !$author) ? null : ['name' => $author->name, 'avatar' => $author->apiAvatarUrl()],
            'is_anonymous' => $isDua ? (bool) $item->is_anonymous : false,
            'title' => $isDua ? null : $item->title,
            'body' => $item->body,
            'photo_url' => $isDua
                ? ($item->image ? Storage::disk('public')->url($item->image) : null)
                : ($item->photo ? Storage::disk('public')->url($item->photo) : null),
            'video_url' => (!$isDua && $item->video) ? Storage::disk('public')->url($item->video) : null,
            // Full ordered carousel — the two fields above stay as the
            // "cover" for any older client/screen that only knows about a
            // single photo/video; this is the one new UI needs to render a
            // multi-photo/video swipe gallery.
            'media' => collect($item->mediaItems())->map(fn ($m) => [
                'type' => $m['type'],
                'url' => Storage::disk('public')->url($m['path']),
            ])->values(),
            'tags' => $isDua ? [] : ($item->tags ?? []),
            'event_at' => $isDua ? null : $item->event_at,
            'is_pinned' => $isDua ? false : (bool) $item->is_pinned,
            'reaction_counts' => $reactionCounts,
            'reaction_types' => collect(Reaction::TYPES)->map(fn ($t) => ['emoji' => $t[0], 'label' => $t[1]])->all(),
            'my_reaction' => $myReaction,
            'comments_count' => (int) ($item->comments_count ?? $item->allComments()->count()),
            // Owner (29 Nov 2026): comments shown under the post in the feed,
            // and how many people have seen it.
            'latest_comments' => $item->allComments()->whereNull('parent_id')->with('user')->latest()->limit(2)->get()
                ->map(fn (Comment $c) => $this->commentPayload($c))->values(),
            'views_count' => (int) ($item->views_count ?? 0),
            'is_saved' => $isSaved,
            // Only ever non-null for a CommunityPost with poll_options set
            // (CommunityPost::isPoll()) — a DuaRequest can never be a poll.
            'poll_results' => (!$isDua && $item->isPoll()) ? $item->pollResults() : null,
            'my_poll_vote' => (!$isDua && $item->isPoll()) ? $item->myPollVote($userId) : null,
            // Publish time, not draft-creation time — same fix as the web's
            // own post-card.blade.php: a post drafted/queued days ahead and
            // only actually published today must show (and sort, see
            // index() below) as today's post, not buried under its
            // original draft timestamp.
            'created_at' => $isDua ? $item->created_at : ($item->published_at ?? $item->created_at),
            // What the mobile app's Share button links to — a real public
            // page for exactly this item (own title/image/excerpt for a
            // WhatsApp/Facebook link preview), not the whole Wall feed. See
            // WallController::showPost()/showDua() (the web controller).
            'share_url' => $isDua ? route('wall.dua.show', $item) : route('wall.post.show', $item),
        ];
    }

    private function commentPayload(Comment $comment): array
    {
        return [
            'id' => $comment->id,
            'author' => $comment->user ? ['name' => $comment->user->name, 'avatar' => $comment->user->apiAvatarUrl()] : null,
            'body' => $comment->body,
            'parent_id' => $comment->parent_id,
            'created_at' => $comment->created_at,
            'replies' => $comment->relationLoaded('replies') ? $comment->replies->map(fn ($r) => $this->commentPayload($r))->all() : [],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $tag = $request->get('tag');
        $page = max(1, (int) $request->get('page', 1));
        $perPage = 10;
        $userId = $request->user()?->id;

        if ($tag && $tag !== 'all' && $tag !== 'dua') {
            $paginated = CommunityPost::published()->withTag($tag)
                ->with(['author', 'reactions', 'savedPosts', 'pollVotes'])
                ->withCount('allComments as comments_count')
                ->orderByDesc('is_pinned')
                // Publish time, not draft-creation time — see itemPayload()'s
                // own comment.
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->paginate($perPage, ['*'], 'page', $page);
        } elseif ($tag === 'dua') {
            $paginated = DuaRequest::where('status', 'approved')
                ->with(['user', 'reactions', 'savedPosts'])
                ->withCount('allComments as comments_count')
                ->orderByDesc('created_at')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $duas = DuaRequest::where('status', 'approved')
                ->with(['user', 'reactions', 'savedPosts'])
                ->withCount('allComments as comments_count')
                ->latest()
                ->limit(300)
                ->get();

            // Proposal-tagged posts (admin's one-click Nikah share — see
            // NikahVerificationController::shareToSocial()) only show under
            // their own tab, not mixed into "All".
            $posts = CommunityPost::published()
                ->whereJsonDoesntContain('tags', 'Proposal')
                ->with(['author', 'reactions', 'savedPosts', 'pollVotes'])
                ->withCount('allComments as comments_count')
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->limit(300)
                ->get();

            $merged = $duas->concat($posts)->sortBy([
                fn ($a, $b) => (($b->is_pinned ?? false) <=> ($a->is_pinned ?? false)),
                fn ($a, $b) => (($b->published_at ?? $b->created_at) <=> ($a->published_at ?? $a->created_at)),
            ])->values();

            $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
                $merged->forPage($page, $perPage),
                $merged->count(),
                $perPage,
                $page,
            );
        }

        if ($userId) {
            $this->recordViews($paginated->getCollection(), $userId);
        }

        $tags = CommunityPost::published()->pluck('tags')->flatten()->filter()->unique()->values();

        return response()->json([
            'items' => $paginated->getCollection()->map(fn (Model $item) => $this->itemPayload($item, $userId))->values(),
            'has_more' => $paginated->hasMorePages(),
            'tags' => $tags,
        ]);
    }

    // One view per member per item: the first time an item comes back in
    // their feed it counts, and its views_count goes up by one.
    private function recordViews($items, int $userId): void
    {
        try {
            foreach ($items->groupBy(fn (Model $m) => get_class($m)) as $class => $group) {
                $ids = $group->pluck('id')->all();
                $seen = DB::table('wall_views')->where('viewable_type', $class)->where('user_id', $userId)
                    ->whereIn('viewable_id', $ids)->pluck('viewable_id')->all();
                $new = array_values(array_diff($ids, $seen));
                if (!$new) {
                    continue;
                }
                DB::table('wall_views')->insertOrIgnore(array_map(fn ($id) => [
                    'viewable_type' => $class, 'viewable_id' => $id, 'user_id' => $userId, 'created_at' => now(),
                ], $new));
                $class::whereIn('id', $new)->increment('views_count');
                foreach ($group as $m) {
                    if (in_array($m->id, $new, true)) {
                        $m->views_count = (int) $m->views_count + 1;
                    }
                }
            }
        } catch (\Throwable $e) {
            // A view count must never break the feed.
            \Log::warning('Wall views not recorded: ' . $e->getMessage());
        }
    }

    public function saved(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $userId = $request->user()->id;

        $paginated = SavedPost::where('user_id', $userId)
            ->with(['saveable' => function ($morphTo) {
                $morphTo->morphWith([
                    DuaRequest::class => ['user', 'reactions', 'savedPosts'],
                    CommunityPost::class => ['author', 'reactions', 'savedPosts', 'pollVotes'],
                ]);
            }])
            ->latest()
            ->paginate(10, ['*'], 'page', $page);

        $items = $paginated->getCollection()
            ->map(fn (SavedPost $sp) => $sp->saveable ? tap($sp->saveable, fn ($m) => $m->loadCount('allComments as comments_count')) : null)
            ->filter()
            ->values();

        return response()->json([
            'items' => $items->map(fn (Model $item) => $this->itemPayload($item, $userId))->values(),
            'has_more' => $paginated->hasMorePages(),
        ]);
    }

    public function storeDua(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'is_anonymous' => ['nullable', 'boolean'],
            // 'image' (singular) kept working for an older app build still
            // sending one file under that key; 'images[]' is the new
            // multi-photo field.
            'image' => ['nullable', 'image', 'max:8192'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:8192'],
        ]);

        $fields = [
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
            'is_anonymous' => $request->boolean('is_anonymous'),
            'status' => 'pending',
        ];

        $files = $request->file('images') ?: ($request->hasFile('image') ? [$request->file('image')] : []);

        if ($files !== []) {
            // Kept small on purpose - this is a feed thumbnail, not a
            // document needing full fidelity, and it's a member upload with
            // no size control on the source photo (unlike admin's Community
            // Posts, which stay at the 1600px default).
            $fields['media'] = collect($files)->map(fn ($file) => [
                'type' => 'image',
                'path' => ImageOptimizer::store($file, 'wall/duas', 'public', maxDimension: 1080, quality: 75),
            ])->values()->all();
        }

        DuaRequest::create($fields);

        return response()->json(['message' => 'Your dua has been submitted and will appear once our team reviews it.'], 201);
    }

    public function react(string $type, int $id, Request $request): JsonResponse
    {
        $item = $this->findItem($type, $id);
        $reactionType = $request->input('type', 'ameen');
        abort_unless(array_key_exists($reactionType, Reaction::TYPES), 422, 'Invalid reaction type.');

        $user = $request->user();
        $existing = Reaction::where('reactable_type', get_class($item))
            ->where('reactable_id', $item->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing && $existing->type === $reactionType) {
            $existing->delete();
        } else {
            $isNew = !$existing;
            if ($existing) {
                $existing->update(['type' => $reactionType]);
            } else {
                Reaction::create([
                    'reactable_type' => get_class($item),
                    'reactable_id' => $item->id,
                    'user_id' => $user->id,
                    'type' => $reactionType,
                ]);
            }

            $authorId = $item instanceof DuaRequest ? $item->user_id : $item->author_id;
            if ($isNew && $authorId && $authorId !== $user->id) {
                try {
                    $author = $item instanceof DuaRequest ? $item->user : $item->author;
                    $author?->notify(new ReactionReceived($item, $user, $reactionType));
                } catch (\Throwable $e) {
                    \Log::error('ReactionReceived notification failed: ' . $e->getMessage());
                }
            }
        }

        $item->load('reactions', 'savedPosts');

        return response()->json($this->itemPayload($item, $user->id));
    }

    // Only 'post' can ever be a poll — findItem() still accepts 'dua' here
    // too and just 404s via isPoll() below rather than needing its own
    // type restriction, consistent with how react()/save() don't special-
    // case 'dua' either.
    public function vote(string $type, int $id, Request $request): JsonResponse
    {
        $item = $this->findItem($type, $id);
        abort_unless($item instanceof CommunityPost && $item->isPoll(), 404);

        $validated = $request->validate([
            'option_index' => ['required', 'integer', 'min:0', 'max:' . (count($item->poll_options) - 1)],
        ]);

        \App\Models\CommunityPostPollVote::updateOrCreate(
            ['community_post_id' => $item->id, 'user_id' => $request->user()->id],
            ['option_index' => $validated['option_index']]
        );

        $item->load('pollVotes');

        return response()->json([
            'poll_results' => $item->pollResults(),
            'my_poll_vote' => $validated['option_index'],
        ]);
    }

    public function save(string $type, int $id, Request $request): JsonResponse
    {
        $item = $this->findItem($type, $id);
        $user = $request->user();

        $existing = SavedPost::where('saveable_type', get_class($item))
            ->where('saveable_id', $item->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
        } else {
            SavedPost::create(['saveable_type' => get_class($item), 'saveable_id' => $item->id, 'user_id' => $user->id]);
        }

        return response()->json(['is_saved' => !$existing]);
    }

    public function comments(string $type, int $id): JsonResponse
    {
        $item = $this->findItem($type, $id);
        $item->load('comments.replies.user', 'comments.user');

        return response()->json(['comments' => $item->comments->map(fn (Comment $c) => $this->commentPayload($c))->values()]);
    }

    public function storeComment(string $type, int $id, Request $request): JsonResponse
    {
        $item = $this->findItem($type, $id);
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'parent_id' => ['nullable', 'integer', 'exists:comments,id'],
        ]);

        $parent = null;
        if (!empty($validated['parent_id'])) {
            $parent = Comment::where('id', $validated['parent_id'])
                ->where('commentable_type', get_class($item))
                ->where('commentable_id', $item->id)
                ->whereNull('parent_id')
                ->first();

            abort_unless($parent, 422, 'Cannot reply to that comment.');
        }

        $user = $request->user();
        $comment = Comment::create([
            'commentable_type' => get_class($item),
            'commentable_id' => $item->id,
            'user_id' => $user->id,
            'parent_id' => $parent?->id,
            'body' => $validated['body'],
        ]);
        $comment->load('user');

        $postAuthor = $item instanceof DuaRequest ? $item->user : $item->author;
        $recipients = collect([$postAuthor, $parent?->user])->filter()->unique('id')->reject(fn ($r) => $r->id === $user->id);
        foreach ($recipients as $recipient) {
            try {
                $recipient->notify(new CommentReceived($comment, $user));
            } catch (\Throwable $e) {
                \Log::error('CommentReceived notification failed: ' . $e->getMessage());
            }
        }

        return response()->json(['comment' => $this->commentPayload($comment)], 201);
    }

    public function destroyComment(Comment $comment, Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless((int) $comment->user_id === (int) $user->id || $user->hasRole('admin'), 403);

        $comment->delete();

        return response()->json(['deleted' => true]);
    }
}
