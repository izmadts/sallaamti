<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\CommunityPostPollVote;
use App\Models\DuaRequest;
use App\Models\Reaction;
use App\Models\SavedPost;
use App\Services\ImageOptimizer;
use App\Services\MemberSocial;
use App\Services\Referrals;
use App\Support\SocialPush;
use App\Support\WallFeed;
use App\Support\WallModeration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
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
            'author' => ($hideAuthor || ! $author) ? null : [
                'id' => $isDua ? $author->id : null, // members only: their public profile
                'name' => $author->name,
                'avatar' => $isDua ? MemberSocial::avatarFor(request()->user(), $author) : $author->apiAvatarUrl(),
                // Shown on the picture; members only (admin posts carry no level).
                'level' => $isDua ? MemberSocial::levelFor(request()->user(), $author) : null,
            ],
            // Old builds show a "Dua request" label for kind dua: every member post
            // is reported as general now (milestone posts keep their kind).
            'kind' => $isDua ? (($item->kind ?? null) === 'milestone' ? 'milestone' : 'general') : null,
            'is_anonymous' => $isDua ? (bool) $item->is_anonymous : false,
            'title' => $isDua ? null : $item->title,
            'body' => $item->body,
            'photo_url' => $isDua
                ? ($item->image ? Storage::disk('public')->url($item->image) : null)
                : ($item->photo ? Storage::disk('public')->url($item->photo) : null),
            'video_url' => (! $isDua && $item->video) ? Storage::disk('public')->url($item->video) : null,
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
            // 30 Dec 2026 (C4): the app shows Report only on other people's posts.
            // Only ever true for the writer, so an anonymous dua stays anonymous.
            'is_mine' => (bool) ($userId && (int) ($isDua ? $item->user_id : $item->author_id) === (int) $userId),
            // Only ever non-null for a CommunityPost with poll_options set
            // (CommunityPost::isPoll()) — a DuaRequest can never be a poll.
            'poll_results' => (! $isDua && $item->isPoll()) ? $item->pollResults() : null,
            'my_poll_vote' => (! $isDua && $item->isPoll()) ? $item->myPollVote($userId) : null,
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
            'share_url' => Referrals::tag($isDua ? route('wall.dua.show', $item) : route('wall.post.show', $item), request()->user()),
        ];
    }

    private function commentPayload(Comment $comment): array
    {
        return [
            'id' => $comment->id,
            'author' => $comment->user ? ['id' => $comment->user->id, 'name' => $comment->user->name, 'avatar' => MemberSocial::avatarFor(request()->user(), $comment->user), 'level' => MemberSocial::levelFor(request()->user(), $comment->user)] : null,
            'body' => $comment->body,
            'parent_id' => $comment->parent_id,
            'created_at' => $comment->created_at,
            // Wall v2 (26 Dec 2026): new fields only, older builds ignore them.
            'is_edited' => $comment->updated_at && $comment->created_at && $comment->updated_at->gt($comment->created_at->copy()->addMinute()),
            'can_edit' => request()->user() && (int) request()->user()->id === (int) $comment->user_id,
            // 29 Dec 2026 (W2): 'pending' = waits for the admin (link / phone from a newer member).
            'status' => $comment->status ?? 'visible',
            'replies' => $comment->relationLoaded('replies') ? $comment->replies->map(fn ($r) => $this->commentPayload($r))->all() : [],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $tag = $request->get('tag');
        $page = max(1, (int) $request->get('page', 1));
        $perPage = 10;
        $userId = $request->user()?->id;

        if ($tag && ! in_array($tag, ['all', 'dua', 'following'], true)) {
            $paginated = CommunityPost::published()->withTag($tag)
                ->with(['author', 'reactions', 'savedPosts', 'pollVotes'])
                ->withCount('allComments as comments_count')
                ->orderByDesc('is_pinned')
                // Publish time, not draft-creation time — see itemPayload()'s
                // own comment.
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->paginate($perPage, ['*'], 'page', $page);
        } elseif ($tag === 'dua' || $tag === 'following') {
            $paginated = WallFeed::memberPosts($tag, $userId, ['user', 'reactions', 'savedPosts'])
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            // Light merge: see App\Support\WallFeed (server 5xx, 29 Nov 2026).
            // Proposal-tagged posts (admin's one-click Nikah share) only show
            // under their own tab, not mixed into "All".
            [$pageItems, $total] = WallFeed::mergedPage(
                $page, $perPage,
                ['user', 'reactions', 'savedPosts'],
                ['author', 'reactions', 'savedPosts', 'pollVotes'],
                excludeProposals: true,
                hideUserIds: MemberSocial::hiddenAuthorIds($userId),
            );
            $paginated = new LengthAwarePaginator($pageItems, $total, $perPage, $page);
        }

        if ($userId) {
            $this->recordViews($paginated->getCollection(), $userId);
        }

        $tags = WallFeed::tags();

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
                if (! $new) {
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
            \Log::warning('Wall views not recorded: '.$e->getMessage());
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
        WallModeration::ensureMayPost($request->user());
        $validated = $request->validate([
            // Text OR photos (owner, 26 Dec 2026: a photo alone is a post too).
            'body' => ['nullable', 'string', 'max:1000', 'required_without_all:image,images'],
            // Still accepted from older builds, but ignored: since 26 Dec 2026
            // every member post is one kind ("general"), no separate dua.
            'kind' => ['nullable', 'string'],
            'is_anonymous' => ['nullable', 'boolean'],
            // 'image' (singular) kept working for an older app build still
            // sending one file under that key; 'images[]' is the new
            // multi-photo field.
            'image' => ['nullable', 'image', 'max:8192'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:8192'],
            'client_ref' => ['nullable', 'string', 'max:64'],
        ]);

        // A retry of a post that already reached us (the app timed out
        // waiting for the answer on a weak connection) gets the first
        // answer again instead of a second, duplicate post (14 Dec 2026).
        $refKey = filled($validated['client_ref'] ?? null)
            ? 'wall-post:'.$request->user()->id.':'.$validated['client_ref']
            : null;
        if ($refKey && ($previous = Cache::get($refKey))) {
            return response()->json($previous, 201);
        }

        $fields = [
            'user_id' => $request->user()->id,
            'kind' => 'general',
            'body' => trim((string) ($validated['body'] ?? '')),
            'is_anonymous' => $request->boolean('is_anonymous'),
            // Level 3 and above post straight away; newer members are reviewed.
            'status' => DuaRequest::statusFor($request->user()),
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

        $post = DuaRequest::create($fields);

        $answer = [
            'message' => $post->status === 'approved'
                ? 'Your post is on the Wall.'
                : 'Your post has been sent and will appear once our team reviews it.',
            'status' => $post->status,
        ];
        if ($refKey) {
            Cache::put($refKey, $answer, now()->addMinutes(30));
        }

        return response()->json($answer, 201);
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
            $isNew = ! $existing;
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
                // Gathered: one push per post per hour (levels plan).
                SocialPush::reaction($item, $item instanceof DuaRequest ? $item->user : $item->author, $user, $reactionType);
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
            'option_index' => ['required', 'integer', 'min:0', 'max:'.(count($item->poll_options) - 1)],
        ]);

        CommunityPostPollVote::updateOrCreate(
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

        return response()->json(['is_saved' => ! $existing]);
    }

    // One Wall item, the same shape as one entry of index()'s feed. A
    // comment/reaction/new-post notification opens exactly this item in
    // the app instead of the top of the whole feed (owner, 22 Dec 2026).
    public function show(string $type, int $id, Request $request): JsonResponse
    {
        $item = $this->findItem($type, $id);
        $item->load($item instanceof DuaRequest ? ['user', 'reactions', 'savedPosts'] : ['author', 'reactions', 'savedPosts']);
        $item->loadCount('allComments as comments_count');

        return response()->json(['item' => $this->itemPayload($item, $request->user()?->id)]);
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
        if (! empty($validated['parent_id'])) {
            $parent = Comment::where('id', $validated['parent_id'])
                ->where('commentable_type', get_class($item))
                ->where('commentable_id', $item->id)
                ->whereNull('parent_id')
                ->first();

            abort_unless($parent, 422, 'Cannot reply to that comment.');
        }

        $user = $request->user();
        WallModeration::ensureMayPost($user);
        $status = WallModeration::commentStatus($user, $validated['body']);
        $comment = Comment::create([
            'commentable_type' => get_class($item),
            'commentable_id' => $item->id,
            'user_id' => $user->id,
            'parent_id' => $parent?->id,
            'body' => $validated['body'],
            'status' => $status,
        ]);
        $comment->load('user');

        if ($status === 'pending') {
            // Not live yet: nobody is notified until the admin lets it through.
            return response()->json([
                'comment' => $this->commentPayload($comment),
                'message' => __('db.Your comment has a link or a phone number, so our team will check it before it shows.'),
            ], 201);
        }

        // Post author, parent comment author and @mentions (levels plan).
        SocialPush::comment($comment, $item, $parent, $user);

        return response()->json(['comment' => $this->commentPayload($comment)], 201);
    }

    // Wall v2 (owner 26 Dec 2026: "edit comments"): the writer fixes their own comment.
    public function updateComment(Comment $comment, Request $request): JsonResponse
    {
        abort_unless((int) $comment->user_id === (int) $request->user()->id, 403);
        $validated = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $comment->update(['body' => trim($validated['body'])] + WallModeration::statusAfterEdit($comment, $request->user(), $validated['body']));

        return response()->json(['comment' => $this->commentPayload($comment->fresh('user')),
            'message' => $comment->status === 'pending' ? __('db.Your comment has a link or a phone number, so our team will check it before it shows.') : null]);
    }

    // W1 (owner, 29 Dec 2026): report a post or a comment. New endpoints, so
    // older builds are not affected. GET report-reasons gives the choices.
    public function reportReasons(): JsonResponse
    {
        return response()->json(['reasons' => WallModeration::reasons()]);
    }

    public function report(string $type, int $id, Request $request): JsonResponse
    {
        return $this->doReport($type, $id, $request);
    }

    public function reportComment(Comment $comment, Request $request): JsonResponse
    {
        return $this->doReport('comment', $comment->id, $request);
    }

    private function doReport(string $type, int $id, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'in:' . implode(',', array_keys(WallModeration::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $result = WallModeration::report($request->user(), $type, $id, $validated['reason'], $validated['note'] ?? null);

        return response()->json([
            'reported' => true,
            'hidden' => $result['hidden'],
            'message' => $result['already']
                ? __('db.You have already reported this. Our team will look at it.')
                : __('db.Thank you. Our team will look at it.'),
        ]);
    }

    public function destroyComment(Comment $comment, Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless((int) $comment->user_id === (int) $user->id || $user->hasRole('admin'), 403);

        $comment->delete();

        return response()->json(['deleted' => true]);
    }
}
