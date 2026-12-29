<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\CommunityPostPollVote;
use App\Models\DuaRequest;
use App\Models\Reaction;
use App\Models\SavedPost;
use App\Services\ImageOptimizer;
use App\Services\MemberSocial;
use App\Support\SocialPush;
use App\Support\WallFeed;
use App\Support\WallModeration;
use App\Support\WallText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WallController extends Controller
{
    // Guest-readable (a good top-of-funnel page — "see what our community is
    // praying for / doing"), but posting/reacting requires login, same as
    // every other social action on the site.
    public function index(Request $request)
    {
        $tag = $request->get('tag');
        $page = $request->get('page', 1);
        $perPage = 10;

        if ($tag && ! in_array($tag, ['all', 'dua', 'following'], true)) {
            // A real CommunityPost tag (Activity/Event/Sermon/anything an
            // admin has used) — single-model query, can paginate directly.
            // Pinned posts lead within their own tag too.
            $items = CommunityPost::published()->withTag($tag)
                ->with(['author', 'reactions', 'savedPosts'])
                ->withCount('allComments as comments_count')
                ->orderByDesc('is_pinned')
                // Publish time, not draft-creation time: a post drafted days
                // ahead and published today must show as today's post.
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->paginate($perPage, ['*'], 'page', $page);
        } elseif ($tag === 'dua' || $tag === 'following') {
            $items = WallFeed::memberPosts($tag, Auth::id(), ['user', 'reactions', 'savedPosts'])
                ->paginate($perPage, ['*'], 'page', $page)->withQueryString();
        } else {
            // No filter — merge both content types (capped at 300 each
            // side). Light merge: see App\Support\WallFeed (server 5xx,
            // 29 Nov 2026).
            [$pageItems, $total] = WallFeed::mergedPage(
                $page, $perPage,
                ['user', 'reactions', 'savedPosts'],
                ['author', 'reactions', 'savedPosts'],
                hideUserIds: MemberSocial::hiddenAuthorIds(Auth::id()),
            );

            $items = new LengthAwarePaginator(
                $pageItems,
                $total,
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        $tags = WallFeed::tags();

        WallText::attachPreviewComments($items->getCollection());

        if ($request->ajax()) {
            return response()->json([
                'html' => view('dua-wall.partials.feed-items', ['items' => $items])->render(),
                'has_more' => $items->hasMorePages(),
            ]);
        }

        return view('dua-wall.index', ['paginated' => $items, 'tags' => $tags, 'activeTag' => $tag ?: 'all']);
    }

    // The target of a member's "Share" button on the mobile app — a real,
    // standalone, publicly-readable page for exactly this one post, so a
    // recipient (logged in or not, and so WhatsApp/Facebook's own link-
    // preview crawler) sees this post's own title/image/excerpt, not the
    // generic Wall feed. Mirrors PostController::show()'s own reasoning for
    // blog posts; reuses post-card.blade.php as-is rather than duplicating it.
    public function showPost(CommunityPost $communityPost)
    {
        abort_unless($communityPost->status === 'published', 404);

        $communityPost->load(['author', 'reactions', 'savedPosts', 'pollVotes']);
        $communityPost->loadCount('allComments as comments_count');
        WallText::attachPreviewComments([$communityPost]);

        return view('dua-wall.show', [
            'partial' => 'dua-wall.partials.post-card',
            'partialData' => ['post' => $communityPost, 'detail' => true],
            'paginated' => $this->singleItemPaginator($communityPost),
            'title' => $communityPost->title ?: Str::limit(strip_tags($communityPost->body), 60),
            'description' => Str::limit(strip_tags($communityPost->body), 160),
            'image' => $this->firstImageUrl($communityPost),
        ]);
    }

    public function showDua(DuaRequest $duaRequest)
    {
        abort_unless($duaRequest->status === 'approved', 404);

        $duaRequest->load(['user', 'reactions', 'savedPosts']);
        $duaRequest->loadCount('allComments as comments_count');
        WallText::attachPreviewComments([$duaRequest]);

        return view('dua-wall.show', [
            'partial' => 'dua-wall.partials.dua-card',
            'partialData' => ['dua' => $duaRequest, 'detail' => true],
            'paginated' => $this->singleItemPaginator($duaRequest),
            'title' => 'A dua from the Sallaamti community',
            'description' => Str::limit(strip_tags($duaRequest->body), 160),
            'image' => $this->firstImageUrl($duaRequest),
        ]);
    }

    // The post page shows only the opened post and its comments (owner 27 Dec 2026:
    // "post ki screen alag se open honi chahiye", no more posts under it).

    // wall-scripts.blade.php (reactions/save/comments/poll-vote — all still
    // meant to work from a shared link) expects a real paginator to read
    // hasMorePages() off of; a single item is always exactly one exhausted
    // page, so "load more" never fires.
    private function singleItemPaginator(Model $item): LengthAwarePaginator
    {
        return new LengthAwarePaginator(collect([$item]), 1, 1, 1);
    }

    private function firstImageUrl(Model $item): ?string
    {
        $first = $item->mediaItems()[0] ?? null;

        return ($first && $first['type'] === 'image') ? Storage::disk('public')->url($first['path']) : null;
    }

    public function store(Request $request)
    {
        // Honeypot: real visitors never see or fill this field, bots that
        // auto-fill every input do. Pretend success so the bot doesn't
        // learn to skip the field next time.
        if ($request->filled('website')) {
            return back()->with('status', __('db.Your post has been sent and will appear once our team reviews it.'));
        }

        $validated = $request->validate([
            // Text OR photos (owner, 26 Dec 2026: a photo alone is a post too).
            'body' => ['nullable', 'string', 'max:1000', 'required_without_all:image,images'],
            'kind' => ['nullable', 'string'], // ignored: one kind of post since 26 Dec 2026
            'is_anonymous' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:8192'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:8192'],
        ], [
            'body.required_without_all' => __('db.Write something or add a photo.'),
        ]);
        WallModeration::ensureMayPost(Auth::user());

        $fields = [
            'user_id' => Auth::id(),
            'kind' => 'general',
            'body' => trim((string) ($validated['body'] ?? '')),
            'is_anonymous' => $request->boolean('is_anonymous'),
            // Level 3 and above post straight away; newer members are reviewed.
            'status' => DuaRequest::statusFor(Auth::user()),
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

        return back()->with('status', $post->status === 'approved'
            ? __('db.Your post is on the Wall.')
            : __('db.Your post has been sent and will appear once our team reviews it.'));
    }

    public function react(DuaRequest $duaRequest, Request $request)
    {
        abort_unless($duaRequest->status === 'approved', 404);

        return response()->json($this->toggleReaction($duaRequest, $request));
    }

    public function postReact(CommunityPost $communityPost, Request $request)
    {
        abort_unless($communityPost->status === 'published', 404);

        return response()->json($this->toggleReaction($communityPost, $request));
    }

    public function save(DuaRequest $duaRequest)
    {
        abort_unless($duaRequest->status === 'approved', 404);

        return response()->json($this->toggleSave($duaRequest));
    }

    public function postSave(CommunityPost $communityPost)
    {
        abort_unless($communityPost->status === 'published', 404);

        return response()->json($this->toggleSave($communityPost));
    }

    // Voting again just changes the vote (updateOrCreate, unique per
    // post+user) — same UX every social platform's own poll uses, not a
    // one-shot "locked in forever" choice.
    public function postVote(Request $request, CommunityPost $communityPost)
    {
        abort_unless($communityPost->status === 'published' && $communityPost->isPoll(), 404);

        $validated = $request->validate([
            'option_index' => ['required', 'integer', 'min:0', 'max:'.(count($communityPost->poll_options) - 1)],
        ]);

        CommunityPostPollVote::updateOrCreate(
            ['community_post_id' => $communityPost->id, 'user_id' => Auth::id()],
            ['option_index' => $validated['option_index']]
        );

        $communityPost->load('pollVotes');

        return response()->json([
            'results' => $communityPost->pollResults(),
            'my_vote' => $validated['option_index'],
        ]);
    }

    // A member's own bookmarked posts — same merged-feed shape as index(),
    // just sourced from SavedPost and ordered by when it was saved rather
    // than when it was posted.
    public function saved(Request $request)
    {
        $page = $request->get('page', 1);
        $perPage = 10;

        $paginated = SavedPost::where('user_id', Auth::id())
            ->with(['saveable' => function ($morphTo) {
                $morphTo->morphWith([
                    DuaRequest::class => ['user', 'reactions', 'savedPosts'],
                    CommunityPost::class => ['author', 'reactions', 'savedPosts'],
                ]);
            }])
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page)
            ->through(function (SavedPost $savedPost) {
                return tap($savedPost->saveable, fn ($model) => $model?->loadCount('allComments as comments_count'));
            });

        if ($request->ajax()) {
            return response()->json([
                'html' => view('dua-wall.partials.feed-items', ['items' => $paginated])->render(),
                'has_more' => $paginated->hasMorePages(),
            ]);
        }

        return view('dua-wall.saved', ['paginated' => $paginated]);
    }

    public function comments(DuaRequest $duaRequest)
    {
        abort_unless($duaRequest->status === 'approved', 404);

        return response()->json(['html' => $this->renderComments($duaRequest)]);
    }

    public function postComments(CommunityPost $communityPost)
    {
        abort_unless($communityPost->status === 'published', 404);

        return response()->json(['html' => $this->renderComments($communityPost)]);
    }

    public function storeComment(DuaRequest $duaRequest, Request $request)
    {
        abort_unless($duaRequest->status === 'approved', 404);

        return $this->createComment($duaRequest, $request);
    }

    public function storePostComment(CommunityPost $communityPost, Request $request)
    {
        abort_unless($communityPost->status === 'published', 404);

        return $this->createComment($communityPost, $request);
    }

    // Live the moment it's posted — comments aren't pre-moderated the way
    // duas are (too high-volume for that to be usable). Deletion is the
    // moderation lever instead: the author or any admin can remove one.
    // Wall v2 (owner 26 Dec 2026: "edit comments"): the writer can fix their own comment.
    public function updateComment(Request $request, Comment $comment)
    {
        abort_unless((int) $comment->user_id === (int) Auth::id(), 403);
        $validated = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $comment->update(['body' => trim($validated['body'])] + WallModeration::statusAfterEdit($comment, Auth::user(), $validated['body']));

        return response()->json(['updated' => true, 'body' => $comment->body, 'body_html' => nl2br(e($comment->body)),
            'message' => $comment->status === 'pending' ? __('db.Your comment has a link or a phone number, so our team will check it before it shows.') : null]);
    }

    // W1 (owner, 29 Dec 2026): report a post or a comment from the website.
    public function report(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', 'in:dua,post,comment'],
            'id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'in:' . implode(',', array_keys(WallModeration::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['reason.required' => __('db.Choose why you are reporting it.')]);
        $result = WallModeration::report(Auth::user(), $validated['type'], (int) $validated['id'], $validated['reason'], $validated['note'] ?? null);

        return response()->json([
            'reported' => true,
            'hidden' => $result['hidden'],
            'message' => $result['already']
                ? __('db.You have already reported this. Our team will look at it.')
                : __('db.Thank you. Our team will look at it.'),
        ]);
    }

    public function destroyComment(Comment $comment)
    {
        abort_unless((int) $comment->user_id === (int) Auth::id() || Auth::user()->hasRole('admin'), 403);

        $comment->delete();

        return response()->json(['deleted' => true]);
    }

    private function createComment(Model $commentable, Request $request)
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'parent_id' => ['nullable', 'integer', 'exists:comments,id'],
        ]);

        $parent = null;
        if (! empty($validated['parent_id'])) {
            $parent = Comment::where('id', $validated['parent_id'])
                ->where('commentable_type', get_class($commentable))
                ->where('commentable_id', $commentable->id)
                ->whereNull('parent_id') // one level deep only — can't reply to a reply
                ->first();

            abort_unless($parent, 422, 'Cannot reply to that comment.');
        }

        WallModeration::ensureMayPost(Auth::user());
        $status = WallModeration::commentStatus(Auth::user(), $validated['body']);
        $comment = Comment::create([
            'commentable_type' => get_class($commentable),
            'commentable_id' => $commentable->id,
            'user_id' => Auth::id(),
            'parent_id' => $parent?->id,
            'body' => $validated['body'],
            'status' => $status,
        ]);
        $comment->load('user');

        if ($status === 'visible') {
            $this->notifyOnComment($commentable, $parent, $comment);
        }

        return response()->json([
            'html' => $this->renderComments($commentable),
            // W2 (29 Dec 2026): a newer member's link / phone waits for the admin.
            'message' => $status === 'pending' ? __('db.Your comment has a link or a phone number, so our team will check it before it shows.') : null,
        ]);
    }

    private function notifyOnComment(Model $commentable, ?Comment $parent, Comment $comment): void
    {
        // Post author, parent comment author and @mentions (levels plan).
        SocialPush::comment($comment, $commentable, $parent, Auth::user());
    }

    private function renderComments(Model $commentable): string
    {
        return view('dua-wall.partials.comment-thread', [
            'commentable' => $commentable,
            'comments' => $commentable->comments,
        ])->render();
    }

    private function toggleReaction(Model $reactable, Request $request): array
    {
        $type = $request->input('type', 'ameen');
        abort_unless(array_key_exists($type, Reaction::TYPES), 422);

        $existing = Reaction::where('reactable_type', get_class($reactable))
            ->where('reactable_id', $reactable->id)
            ->where('user_id', Auth::id())
            ->first();

        if ($existing && $existing->type === $type) {
            // Tapping the same reaction again removes it.
            $existing->delete();
            $reacted = false;
            $activeType = null;
        } else {
            $isNew = ! $existing;

            if ($existing) {
                $existing->update(['type' => $type]);
            } else {
                Reaction::create([
                    'reactable_type' => get_class($reactable),
                    'reactable_id' => $reactable->id,
                    'user_id' => Auth::id(),
                    'type' => $type,
                ]);
            }

            $reacted = true;
            $activeType = $type;

            $authorId = $reactable instanceof DuaRequest ? $reactable->user_id : $reactable->author_id;

            if ($isNew && $authorId && $authorId !== Auth::id()) {
                // Gathered: one push per post per hour (levels plan).
                SocialPush::reaction($reactable, $reactable instanceof DuaRequest ? $reactable->user : $reactable->author, Auth::user(), $type);
            }
        }

        return [
            'reacted' => $reacted,
            'type' => $activeType,
            'count' => $reactable->reactions()->count(),
        ];
    }

    private function toggleSave(Model $saveable): array
    {
        $existing = SavedPost::where('saveable_type', get_class($saveable))
            ->where('saveable_id', $saveable->id)
            ->where('user_id', Auth::id())
            ->first();

        if ($existing) {
            $existing->delete();
            $saved = false;
        } else {
            SavedPost::create([
                'saveable_type' => get_class($saveable),
                'saveable_id' => $saveable->id,
                'user_id' => Auth::id(),
            ]);
            $saved = true;
        }

        return ['saved' => $saved];
    }
}
