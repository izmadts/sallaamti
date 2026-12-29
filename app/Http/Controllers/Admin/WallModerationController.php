<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\DuaRequest;
use App\Models\User;
use App\Models\WallReport;
use App\Support\AdminBadges;
use App\Support\WallModeration;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

// Admin > Wall > Reports and Comments (owner, 29 Dec 2026, W1 + W2).
class WallModerationController extends Controller
{
    public function reports(Request $request)
    {
        $tab = $request->get('tab') === 'done' ? 'done' : 'open';

        // One row per reported item, newest report first.
        $groups = WallReport::with('reporter:id,name')
            ->when($tab === 'open', fn ($q) => $q->where('status', 'open'), fn ($q) => $q->where('status', '!=', 'open'))
            ->latest()->limit(500)->get()
            ->groupBy(fn ($r) => $r->item_type . ':' . $r->item_id);

        $page = max(1, (int) $request->get('page', 1));
        $perPage = 20;
        $slice = $groups->slice(($page - 1) * $perPage, $perPage);
        $items = $this->loadItems($slice);

        $rows = $slice->map(function (Collection $reports, string $key) use ($items) {
            [$type, $id] = explode(':', $key);
            $item = $items[$key] ?? null;
            $author = $item ? ($type === 'post' ? $item->author : $item->user) : null;

            return [
                'type' => $type,
                'id' => (int) $id,
                'item' => $item,
                'author' => $author,
                'reports' => $reports,
                'reasons' => $reports->countBy('reason'),
            ];
        })->values();

        return view('admin.wall.reports', [
            'rows' => $rows,
            'tab' => $tab,
            'openCount' => WallModeration::openReportsCount(),
            'pendingComments' => Comment::where('status', 'pending')->count(),
            'hasMore' => $groups->count() > $page * $perPage,
            'page' => $page,
        ]);
    }

    private function loadItems(Collection $groups): array
    {
        $ids = ['dua' => [], 'post' => [], 'comment' => []];
        foreach ($groups->keys() as $key) {
            [$type, $id] = explode(':', $key);
            $ids[$type][] = (int) $id;
        }
        $out = [];
        foreach (DuaRequest::with('user')->whereIn('id', $ids['dua'])->get() as $m) {
            $out['dua:' . $m->id] = $m;
        }
        foreach (CommunityPost::with('author')->whereIn('id', $ids['post'])->get() as $m) {
            $out['post:' . $m->id] = $m;
        }
        foreach (Comment::with('user')->whereIn('id', $ids['comment'])->get() as $m) {
            $out['comment:' . $m->id] = $m;
        }

        return $out;
    }

    public function resolve(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', 'in:dua,post,comment'],
            'id' => ['required', 'integer'],
            'decision' => ['required', 'in:removed,kept'],
        ]);
        WallModeration::resolve($validated['type'], (int) $validated['id'], $validated['decision'], $request->user());

        return back()->with('status', $validated['decision'] === 'removed'
            ? 'Removed from the Wall. The reports are closed.'
            : 'Kept on the Wall. The reports are closed.');
    }

    // Stop (or allow again) a member posting and commenting on the Wall.
    public function block(Request $request, User $user)
    {
        $validated = $request->validate(['days' => ['required', 'integer', 'in:0,3,7,30,365']]);
        abort_if($user->hasRole('admin'), 422, 'An admin cannot be blocked.');
        $days = (int) $validated['days'];
        $user->forceFill(['wall_blocked_until' => $days ? now()->addDays($days) : null])->save();

        return back()->with('status', $days
            ? "{$user->name} cannot post or comment on the Wall for {$days} days."
            : "{$user->name} can post on the Wall again.");
    }

    public function comments(Request $request)
    {
        $tab = in_array($request->get('tab'), ['all', 'hidden'], true) ? $request->get('tab') : 'pending';
        $search = trim((string) $request->get('search'));

        $comments = Comment::with(['user:id,name,email,phone,wall_blocked_until', 'commentable'])
            ->when($tab === 'pending', fn ($q) => $q->where('status', 'pending'))
            ->when($tab === 'hidden', fn ($q) => $q->where('status', 'hidden'))
            ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('body', 'like', '%' . addcslashes($search, '%_\\') . '%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%'))))
            ->latest()->paginate(30)->withQueryString();

        return view('admin.wall.comments', [
            'comments' => $comments,
            'tab' => $tab,
            'search' => $search,
            'pendingCount' => Comment::where('status', 'pending')->count(),
            'openReports' => WallModeration::openReportsCount(),
        ]);
    }

    public function approveComment(Comment $comment)
    {
        $wasPending = $comment->status === 'pending';
        $comment->forceFill(['status' => 'visible'])->save();
        // Reports on a hidden comment are closed as "kept".
        WallReport::where('item_type', 'comment')->where('item_id', $comment->id)->where('status', 'open')
            ->update(['status' => 'kept', 'handled_by' => auth()->id(), 'handled_at' => now()]);
        if ($wasPending && $comment->commentable && $comment->user) {
            // Held back until now: the post's author hears about it now.
            rescue(fn () => \App\Support\SocialPush::comment($comment, $comment->commentable, $comment->parent, $comment->user), null, false);
        }
        AdminBadges::flush();

        return back()->with('status', 'Comment is now on the Wall.');
    }

    public function hideComment(Comment $comment)
    {
        $comment->forceFill(['status' => 'hidden'])->save();
        WallReport::where('item_type', 'comment')->where('item_id', $comment->id)->where('status', 'open')
            ->update(['status' => 'removed', 'handled_by' => auth()->id(), 'handled_at' => now()]);
        AdminBadges::flush();

        return back()->with('status', 'Comment hidden from the Wall.');
    }

    public function destroyComment(Comment $comment)
    {
        $comment->delete();
        AdminBadges::flush();

        return back()->with('status', 'Comment deleted.');
    }
}
