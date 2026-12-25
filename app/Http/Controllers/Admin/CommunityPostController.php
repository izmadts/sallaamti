<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\PrepareCommunityPostMediaJob;
use App\Models\CommunityPost;
use App\Models\Setting;
use App\Models\SocialAccount;
use App\Services\CommunityPostPublisher;
use App\Services\ImageOptimizer;
use App\Services\VideoDuration;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CommunityPostController extends Controller
{
    public function __construct(private CommunityPostPublisher $publisher) {}

    public function index(Request $request)
    {
        $tag = $request->get('tag');

        $query = CommunityPost::with(['author', 'socialDispatches'])->withCount('pollVotes')->orderByDesc('is_pinned')->latest();
        if ($tag) {
            $query->withTag($tag);
        }
        $posts = $query->get();

        $tags = CommunityPost::pluck('tags')->flatten()->filter()->unique()->values();
        $scheduledCount = CommunityPost::where('status', 'scheduled')->count();

        return view('admin.community-posts.index', ['posts' => $posts, 'tags' => $tags, 'activeTag' => $tag, 'scheduledCount' => $scheduledCount]);
    }

    // Owner, 14 Dec 2026: admin sees each option's votes and who voted for
    // what; ?format=csv downloads the same list.
    public function pollResults(Request $request, CommunityPost $community_post)
    {
        abort_unless($community_post->isPoll(), 404);

        $community_post->load(['pollVotes' => fn ($q) => $q->with('user:id,name,email,phone')->latest('updated_at')]);
        $results = $community_post->pollResults();
        $options = collect($community_post->poll_options)->values();

        if ($request->query('format') === 'csv') {
            $filename = 'poll-'.$community_post->id.'-results.csv';

            return response()->streamDownload(function () use ($community_post, $options, $results) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Urdu
                fputcsv($out, ['Option', 'Votes', 'Percent']);
                foreach ($results as $row) {
                    fputcsv($out, [$row['label'], $row['votes'], $row['percentage'].'%']);
                }
                fputcsv($out, []);
                fputcsv($out, ['Member', 'Email', 'Phone', 'Voted for', 'Voted at']);
                foreach ($community_post->pollVotes as $vote) {
                    fputcsv($out, [
                        $vote->user?->name ?? 'Deleted member',
                        $vote->user?->email,
                        $vote->user?->phone,
                        $options->get($vote->option_index, '?'),
                        $vote->updated_at?->timezone('Asia/Karachi')->format('Y-m-d H:i'),
                    ]);
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('admin.community-posts.poll-results', [
            'post' => $community_post,
            'results' => $results,
            'options' => $options,
            'votes' => $community_post->pollVotes,
            'filter' => $request->filled('option') ? (int) $request->query('option') : null,
        ]);
    }

    public function create()
    {
        return view('admin.community-posts.create', ['connectedPlatforms' => $this->connectedPlatforms()]);
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);

        $validated['is_announcement'] = $request->boolean('is_announcement');
        $validated['tags'] = $this->buildTags($request->input('tags'), $validated['is_announcement']);
        $validated['social_targets'] = $this->parseSocialTargets($request);
        $validated['body'] = HtmlSanitizer::clean($validated['body']);
        $validated['author_id'] = Auth::id();
        $validated['status'] = $request->boolean('publish') ? 'published' : 'draft';
        $validated['published_at'] = $validated['status'] === 'published' ? now() : null;
        $validated['poll_options'] = $this->normalizePollOptions($validated['poll_options'] ?? []);

        if ($request->hasFile('media')) {
            $validated['media'] = $this->storeMediaFiles($request->file('media'));
        }

        $post = CommunityPost::create($validated);

        $this->afterMediaSaved($post, $post->status === 'published');

        return redirect()->route('admin.community-posts.index')->with('status', 'Post added.');
    }

    public function edit(CommunityPost $community_post)
    {
        return view('admin.community-posts.edit', ['post' => $community_post, 'connectedPlatforms' => $this->connectedPlatforms()]);
    }

    public function update(Request $request, CommunityPost $community_post)
    {
        $wasPublished = $community_post->status === 'published';
        $isScheduled = $community_post->status === 'scheduled';

        $validated = $this->validated($request);

        $validated['is_announcement'] = $request->boolean('is_announcement');
        $validated['tags'] = $this->buildTags($request->input('tags'), $validated['is_announcement']);
        $validated['social_targets'] = $this->parseSocialTargets($request);
        $validated['body'] = HtmlSanitizer::clean($validated['body']);
        // Overwrites the option list outright — an admin changing the
        // wording (or count) of options after votes exist is a known,
        // accepted simplification, not versioned/protected against: an
        // existing vote's option_index can end up pointing at a
        // since-edited label. No different from editing a live post's body
        // after comments already reference the original wording.
        $validated['poll_options'] = $this->normalizePollOptions($validated['poll_options'] ?? []);

        // A scheduled post's status/queue position is only ever changed by
        // the dedicated Queue actions (Post Now / reorder / delete) — a
        // normal caption edit shouldn't silently knock it out of the queue.
        if (! $isScheduled) {
            $validated['status'] = $request->boolean('publish') ? 'published' : 'draft';
            $validated['published_at'] = $validated['status'] === 'published'
                ? ($community_post->published_at ?? now())
                : null;
        }

        if ($request->hasFile('media')) {
            $this->deleteMediaFiles($community_post->mediaItems());
            $validated['media'] = $this->storeMediaFiles($request->file('media'));
        }

        $community_post->update($validated);

        $this->afterMediaSaved($community_post, ! $wasPublished && $community_post->status === 'published');

        return redirect()->route('admin.community-posts.index')->with('status', 'Post updated.');
    }

    public function destroy(CommunityPost $community_post)
    {
        $this->deleteMediaFiles($community_post->mediaItems());
        $community_post->delete();

        return back()->with('status', 'Post deleted.');
    }

    public function toggle(CommunityPost $community_post)
    {
        abort_if($community_post->status === 'scheduled', 422, 'Use the Queue page to publish a scheduled post.');

        $wasPublished = $community_post->status === 'published';

        $community_post->update([
            'status' => $wasPublished ? 'draft' : 'published',
            'published_at' => $wasPublished ? null : ($community_post->published_at ?? now()),
        ]);

        if (! $wasPublished) {
            $this->publisher->dispatchSocialPosts($community_post);
        }

        return back()->with('status', 'Updated.');
    }

    public function togglePin(CommunityPost $community_post)
    {
        $pinned = $community_post->is_pinned;

        $community_post->update([
            'is_pinned' => ! $pinned,
            'pinned_at' => $pinned ? null : now(),
        ]);

        return back()->with('status', $pinned ? 'Unpinned.' : 'Pinned to the top of the Wall.');
    }

    // ===== Bulk upload — old photos/videos become scheduled posts =====

    public function bulkUpload()
    {
        return view('admin.community-posts.bulk-upload', ['connectedPlatforms' => $this->connectedPlatforms()]);
    }

    public function bulkStore(Request $request)
    {
        $validated = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:30'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm', 'max:51200'],
            'tags' => ['nullable', 'string'],
            'hashtags' => ['nullable', 'string', 'max:500'],
            'mode' => ['nullable', 'in:instant,queue'],
        ]);

        $tags = $this->parseTags($validated['tags'] ?? null);
        $socialTargets = $this->parseSocialTargets($request);
        $instant = ($validated['mode'] ?? 'instant') === 'instant';
        $nextPosition = (int) (CommunityPost::where('status', 'scheduled')->max('queue_position') ?? -1) + 1;

        $posts = [];

        foreach ($request->file('files') as $file) {
            $post = CommunityPost::create([
                'author_id' => Auth::id(),
                'title' => Str::of($file->getClientOriginalName())->beforeLast('.')->replace(['-', '_'], ' ')->title()->limit(150),
                'body' => '',
                'tags' => $tags,
                'hashtags' => $validated['hashtags'] ?? null,
                'social_targets' => $socialTargets,
                'status' => $instant ? 'published' : 'scheduled',
                'published_at' => $instant ? now() : null,
                'queue_position' => $instant ? null : $nextPosition++,
            ]);

            $post->update(['media' => $this->storeMediaFiles([$file])]);

            $posts[] = $post;
        }

        $count = count($posts);

        foreach ($posts as $post) {
            $this->afterMediaSaved($post, $instant);
        }

        if ($instant) {

            return redirect()->route('admin.community-posts.index')->with('status', "{$count} ".Str::plural('item', $count).' published to the Wall.');
        }

        return redirect()->route('admin.community-posts.queue')->with('status', "{$count} ".Str::plural('item', $count).' added to the queue — edit captions before they go out.');
    }

    // ===== Queue — drag-and-drop ordering + manual "post now" =====

    public function queue()
    {
        $posts = CommunityPost::scheduled()->get();
        $batchSize = (int) Setting::get('scheduled_batch_size', 3);
        $batchTime = Setting::get('scheduled_batch_time', '09:00');

        return view('admin.community-posts.queue', compact('posts', 'batchSize', 'batchTime'));
    }

    public function queueReorder(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:community_posts,id'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['ids'] as $position => $id) {
                CommunityPost::where('id', $id)->where('status', 'scheduled')->update(['queue_position' => $position]);
            }
        });

        return response()->json(['status' => 'ok']);
    }

    public function queuePublishNow(CommunityPost $community_post)
    {
        abort_unless($community_post->status === 'scheduled', 404);

        $this->publisher->publish($community_post);

        return back()->with('status', 'Published now.');
    }

    private function connectedPlatforms(): array
    {
        return SocialAccount::where('status', 'connected')->pluck('platform')->all();
    }

    // No server-side compression — the host this runs on doesn't have
    // ffmpeg, and installing one isn't guaranteed across every shared host
    // this app might run on. Capping length instead keeps uploads small by
    // construction: a Reel/Shorts-length clip at any reasonable bitrate is
    // nowhere near the 50MB ceiling, so admin only needs to trim before
    // uploading, not re-encode.
    private const MAX_VIDEO_SECONDS = 90;

    // Blank inputs (an admin left a trailing "Add option" row empty) are
    // dropped and the array reindexed from 0 — option_index on a vote has
    // to line up with this exact array's keys. Fewer than 2 real options
    // left means "not a poll" (null), same as never having typed any.
    private function normalizePollOptions(array $raw): ?array
    {
        $options = collect($raw)->map(fn ($v) => trim((string) $v))->filter()->values()->all();

        return count($options) >= 2 ? $options : null;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string'],
            'event_at' => ['nullable', 'date'],
            'hashtags' => ['nullable', 'string', 'max:500'],
            'poll_options' => ['nullable', 'array', 'max:6'],
            'poll_options.*' => ['nullable', 'string', 'max:120'],
            'media' => ['nullable', 'array', 'max:10'],
            'media.*' => [
                'file',
                'mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm',
                'max:51200',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! str_starts_with($value->getMimeType(), 'video/')) {
                        return;
                    }

                    $seconds = VideoDuration::seconds($value);

                    // A duration getID3 couldn't read is let through rather
                    // than blocked — an unreadable-but-genuinely-short clip
                    // shouldn't fail uploads just because this check failed.
                    if ($seconds !== null && $seconds > self::MAX_VIDEO_SECONDS) {
                        $fail('This video is too long — please keep it under '.self::MAX_VIDEO_SECONDS.' seconds (Reel/Shorts length). Trim it and try again.');
                    }
                },
            ],
        ]);
    }

    /**
     * @param  UploadedFile[]  $files
     * @return array<int, array{type: string, path: string}>
     */
    private function storeMediaFiles(array $files): array
    {
        return collect($files)->map(function ($file) {
            if (str_starts_with($file->getMimeType(), 'video/')) {
                // Stored as-is — no ffmpeg on this host to compress with.
                // The reel-length + size caps in validated() are the guard.
                return ['type' => 'video', 'path' => $file->store('community-posts/videos', 'public')];
            }

            // GIFs are never resized (ImageOptimizer keeps them as they are).
            if (strtolower((string) $file->getMimeType()) === 'image/gif') {
                return ['type' => 'image', 'path' => ImageOptimizer::store($file, 'community-posts', 'public')];
            }

            // Resized later by PrepareCommunityPostMediaJob, not in this
            // request (25 Dec 2026: resizing here caused 504s on Publish).
            return ['type' => 'image', 'path' => $file->store(rtrim(PrepareCommunityPostMediaJob::INCOMING, '/'), 'public')];
        })->values()->all();
    }

    // New photos still waiting to be resized: the queued job resizes them and
    // then sends the post to social media. Otherwise social goes out now.
    private function afterMediaSaved(CommunityPost $post, bool $sendToSocial): void
    {
        if (PrepareCommunityPostMediaJob::hasIncoming($post->mediaItems())) {
            PrepareCommunityPostMediaJob::dispatch($post, $sendToSocial);

            return;
        }

        if ($sendToSocial) {
            $this->publisher->dispatchSocialPosts($post);
        }
    }

    /** @param array<int, array{type: string, path: string}> $items */
    private function deleteMediaFiles(array $items): void
    {
        foreach ($items as $item) {
            Storage::disk('public')->delete($item['path']);
        }
    }

    private function parseTags(?string $raw): array
    {
        if (! $raw) {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn ($t) => trim($t))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    // 'Announcement' is auto-added/removed from the freeform tags rather
    // than living only in is_announcement, so the Wall's existing tag-filter
    // mechanism (WallController::index(), same as 'Proposal') picks it up
    // with no extra filtering code — is_announcement itself is still the
    // thing that actually gates the mandatory member notification below.
    private function buildTags(?string $raw, bool $isAnnouncement): array
    {
        $tags = collect($this->parseTags($raw))->reject(fn ($t) => $t === 'Announcement');

        if ($isAnnouncement) {
            $tags->push('Announcement');
        }

        return $tags->unique()->values()->all();
    }

    private function parseSocialTargets(Request $request): array
    {
        return collect($request->input('social_targets', []))
            ->filter(fn ($platform) => in_array($platform, SocialAccount::PLATFORMS, true))
            ->values()
            ->all();
    }
}
