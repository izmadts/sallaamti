<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">🚩 Wall Reports</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">
            @include('admin.wall._tabs')

            <div class="bg-white rounded-xl shadow-sm p-4 text-sm text-gray-600">
                Members report a post or a comment here. <strong>3 reports</strong> hide a member's post or a comment until you decide.
                <span class="block mt-1"><strong>Remove</strong> takes it off the Wall. <strong>Keep</strong> puts it back and closes the reports. <strong>Block</strong> stops the writer posting and commenting for some days.</span>
            </div>

            <div class="flex gap-2">
                <a href="{{ route('admin.wall.reports') }}" class="px-3 py-1.5 rounded-full text-xs font-semibold border-2 {{ $tab === 'open' ? 'border-teal-600 text-teal-800 bg-teal-50' : 'border-gray-200 text-gray-600 bg-white' }}">Waiting ({{ $openCount }})</a>
                <a href="{{ route('admin.wall.reports', ['tab' => 'done']) }}" class="px-3 py-1.5 rounded-full text-xs font-semibold border-2 {{ $tab === 'done' ? 'border-teal-600 text-teal-800 bg-teal-50' : 'border-gray-200 text-gray-600 bg-white' }}">Decided</a>
            </div>

            @forelse ($rows as $row)
                @php
                    $item = $row['item'];
                    $author = $row['author'];
                    $typeLabel = ['dua' => 'Member post', 'post' => 'Admin post', 'comment' => 'Comment'][$row['type']];
                    $isHidden = $item && (($row['type'] === 'dua' && $item->status === 'hidden') || ($row['type'] === 'comment' && $item->status === 'hidden') || ($row['type'] === 'post' && $item->status !== 'published'));
                    $link = match (true) {
                        ! $item => null,
                        $row['type'] === 'dua' => route('wall.dua.show', $item),
                        $row['type'] === 'post' => route('wall.post.show', $item),
                        default => $item->commentable_type === \App\Models\DuaRequest::class
                            ? route('wall.dua.show', $item->commentable_id)
                            : route('wall.post.show', $item->commentable_id),
                    };
                @endphp
                <div class="bg-white rounded-xl shadow-sm p-4 sm:p-5 border-l-4 {{ $isHidden ? 'border-red-400' : 'border-amber-400' }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-bold px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ $typeLabel }} #{{ $row['id'] }}</span>
                                <span class="font-bold px-2 py-0.5 rounded-full bg-red-100 text-red-700">🚩 {{ $row['reports']->count() }} report(s)</span>
                                @if ($isHidden)<span class="font-bold px-2 py-0.5 rounded-full bg-red-600 text-white">Hidden now</span>@endif
                                @foreach ($row['reasons'] as $reason => $n)
                                    <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800">{{ \App\Support\WallModeration::REASONS[$reason] ?? $reason }} × {{ $n }}</span>
                                @endforeach
                            </div>
                            <p class="mt-2 text-sm font-semibold text-gray-800">
                                {{ $author?->name ?? 'Deleted account' }}
                                @if ($author?->wall_blocked_until && $author->wall_blocked_until->isFuture())
                                    <span class="text-xs font-semibold text-red-600">· blocked until {{ $author->wall_blocked_until->format('d M Y') }}</span>
                                @endif
                            </p>
                            @if ($item)
                                <p class="mt-1 text-sm text-gray-700 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($row['type'] === 'post' ? trim(($item->title ? $item->title . "\n" : '') . strip_tags((string) $item->body)) : (string) $item->body, 600) }}</p>
                                @if ($link)<a href="{{ $link }}" target="_blank" rel="noopener" class="inline-block mt-1 text-xs font-semibold text-teal-700 hover:underline">Open on the Wall ↗</a>@endif
                            @else
                                <p class="mt-1 text-sm text-gray-400">This was deleted.</p>
                            @endif
                            <details class="mt-2 text-xs text-gray-500">
                                <summary class="cursor-pointer font-semibold">Who reported</summary>
                                <ul class="mt-1 space-y-1">
                                    @foreach ($row['reports'] as $r)
                                        <li>{{ $r->reporter?->name ?? 'Deleted account' }} · {{ \App\Support\WallModeration::REASONS[$r->reason] ?? $r->reason }} · {{ $r->created_at->diffForHumans() }}@if ($r->note) · “{{ $r->note }}”@endif @if ($r->status !== 'open') · <strong>{{ $r->status }}</strong>@endif</li>
                                    @endforeach
                                </ul>
                            </details>
                        </div>

                        @if ($tab === 'open')
                        <div class="flex flex-col gap-2 w-full sm:w-auto">
                            @can('wall.manage')
                            <form method="POST" action="{{ route('admin.wall.reports.resolve') }}" onsubmit="return confirm('Remove this from the Wall?')">
                                @csrf
                                <input type="hidden" name="type" value="{{ $row['type'] }}"><input type="hidden" name="id" value="{{ $row['id'] }}"><input type="hidden" name="decision" value="removed">
                                <button class="w-full bg-red-600 hover:bg-red-700 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm transition hover:-translate-y-0.5">🗑️ Remove</button>
                            </form>
                            <form method="POST" action="{{ route('admin.wall.reports.resolve') }}">
                                @csrf
                                <input type="hidden" name="type" value="{{ $row['type'] }}"><input type="hidden" name="id" value="{{ $row['id'] }}"><input type="hidden" name="decision" value="kept">
                                <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm transition hover:-translate-y-0.5">✅ Keep</button>
                            </form>
                            @if ($author && ! $author->hasRole('admin'))
                                @include('admin.wall._block', ['member' => $author])
                            @endif
                            @endcan
                        </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl shadow-sm p-8 text-center text-gray-500">{{ $tab === 'open' ? '🎉 No reports waiting.' : 'Nothing decided yet.' }}</div>
            @endforelse

            <div class="flex justify-between">
                @if ($page > 1)<a href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}" class="text-sm font-semibold text-teal-700">← Newer</a>@else<span></span>@endif
                @if ($hasMore)<a href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}" class="text-sm font-semibold text-teal-700">Older →</a>@endif
            </div>
        </div>
    </div>
</x-admin-layout>
