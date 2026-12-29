<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">💬 Wall Comments</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">
            @include('admin.wall._tabs')

            <div class="bg-white rounded-xl shadow-sm p-4 text-sm text-gray-600">
                A comment with a <strong>link or a phone number</strong> from a member below Level 3 waits here until you let it through.
                Comments hidden by 3 reports are under <strong>Hidden</strong>.
            </div>

            <form method="GET" class="bg-white rounded-xl shadow-sm p-3 flex flex-wrap items-end gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="flex-1 min-w-[12rem]">
                    <label class="text-xs text-gray-500">Search the comment text or the writer's name</label>
                    <input type="search" name="search" value="{{ $search }}" class="w-full border-gray-300 rounded-lg text-sm" placeholder="e.g. 0300, http, a name">
                </div>
                <button class="bg-teal-700 hover:bg-teal-800 text-white text-sm font-semibold px-4 py-2 rounded-lg transition hover:-translate-y-0.5">Search</button>
            </form>

            <div class="flex gap-2">
                @foreach (['pending' => 'Waiting (' . $pendingCount . ')', 'hidden' => 'Hidden', 'all' => 'All, newest first'] as $key => $label)
                    <a href="{{ route('admin.wall.comments', ['tab' => $key, 'search' => $search ?: null]) }}" class="px-3 py-1.5 rounded-full text-xs font-semibold border-2 {{ $tab === $key ? 'border-teal-600 text-teal-800 bg-teal-50' : 'border-gray-200 text-gray-600 bg-white' }}">{{ $label }}</a>
                @endforeach
            </div>

            <div class="space-y-3">
                @forelse ($comments as $comment)
                    @php
                        $onDua = $comment->commentable_type === \App\Models\DuaRequest::class;
                        $postLink = $onDua ? route('wall.dua.show', $comment->commentable_id) : route('wall.post.show', $comment->commentable_id);
                        $badge = ['pending' => 'bg-amber-100 text-amber-800', 'hidden' => 'bg-red-100 text-red-700', 'visible' => 'bg-green-100 text-green-800'][$comment->status] ?? 'bg-gray-100 text-gray-700';
                    @endphp
                    <div class="bg-white rounded-xl shadow-sm p-4 flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-bold px-2 py-0.5 rounded-full {{ $badge }}">{{ ['pending' => 'Waiting', 'hidden' => 'Hidden', 'visible' => 'On the Wall'][$comment->status] ?? $comment->status }}</span>
                                <span class="font-semibold text-gray-800">{{ $comment->user?->name ?? 'Deleted account' }}</span>
                                <span class="text-gray-400">{{ $comment->created_at->format('d M Y, h:i A') }}</span>
                                @if ($comment->user?->wall_blocked_until && $comment->user->wall_blocked_until->isFuture())
                                    <span class="font-semibold text-red-600">blocked until {{ $comment->user->wall_blocked_until->format('d M') }}</span>
                                @endif
                            </div>
                            <p class="mt-1.5 text-sm text-gray-800 whitespace-pre-line break-words">{{ $comment->body }}</p>
                            <a href="{{ $postLink }}" target="_blank" rel="noopener" class="inline-block mt-1 text-xs font-semibold text-teal-700 hover:underline">On {{ $onDua ? 'member post' : 'admin post' }} #{{ $comment->commentable_id }} ↗</a>
                        </div>
                        <div class="flex flex-wrap sm:flex-col gap-2">
                            @can('wall.manage')
                                @if ($comment->status !== 'visible')
                                    <form method="POST" action="{{ route('admin.wall.comments.approve', $comment) }}">@csrf
                                        <button class="bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm transition hover:-translate-y-0.5">✅ Show on Wall</button>
                                    </form>
                                @endif
                                @if ($comment->status !== 'hidden')
                                    <form method="POST" action="{{ route('admin.wall.comments.hide', $comment) }}">@csrf
                                        <button class="bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm transition hover:-translate-y-0.5">🙈 Hide</button>
                                    </form>
                                @endif
                            @endcan
                            @can('wall.delete')
                                <form method="POST" action="{{ route('admin.wall.comments.destroy', $comment) }}" onsubmit="return confirm('Delete this comment for good?')">@csrf @method('DELETE')
                                    <button class="bg-red-600 hover:bg-red-700 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm transition hover:-translate-y-0.5">🗑️ Delete</button>
                                </form>
                            @endcan
                            @can('wall.manage')
                                @if ($comment->user && ! $comment->user->hasRole('admin'))
                                    @include('admin.wall._block', ['member' => $comment->user])
                                @endif
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="bg-white rounded-xl shadow-sm p-8 text-center text-gray-500">{{ $tab === 'pending' ? '🎉 No comments waiting.' : 'No comments found.' }}</div>
                @endforelse
            </div>

            {{ $comments->links() }}
        </div>
    </div>
</x-admin-layout>
