<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.community-posts.index') }}" class="text-gray-400 hover:text-gray-600">Community Posts</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">Poll results</span>
        </div>
    </x-slot>

    @php
        $total = collect($results)->sum('votes');
        $colors = ['#0d6b6b', '#8b4a52', '#d97706', '#2563eb', '#7c3aed', '#059669'];
        $shown = $filter === null ? $votes : $votes->where('option_index', $filter);
    @endphp

    <div class="max-w-4xl space-y-4">
        <div class="bg-white rounded-xl shadow-sm p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-teal-700 uppercase tracking-wide">📊 Poll</p>
                    <h1 class="text-lg font-bold text-gray-900">{{ $post->title }}</h1>
                    <p class="text-sm text-gray-500">{{ $total }} {{ \Illuminate\Support\Str::plural('vote', $total) }} · {{ ucfirst($post->status) }}</p>
                </div>
                <div class="flex gap-2">
                    <a href="{{ route('admin.community-posts.poll-results', [$post, 'format' => 'csv']) }}"
                        class="inline-flex items-center gap-1 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm hover:-translate-y-0.5 hover:shadow transition" style="background:#0d6b6b">
                        ⬇ Download CSV
                    </a>
                    @can('community-posts.manage')
                    <a href="{{ route('admin.community-posts.edit', $post) }}" class="inline-flex items-center text-sm font-semibold px-4 py-2 rounded-lg bg-amber-100 text-amber-800 hover:-translate-y-0.5 transition">✏️ Edit post</a>
                    @endcan
                </div>
            </div>

            <div class="mt-5 space-y-3">
                @foreach ($results as $row)
                @php $color = $colors[$row['index'] % count($colors)]; @endphp
                <a href="{{ route('admin.community-posts.poll-results', [$post, 'option' => $row['index']]) }}" class="block group">
                    <div class="flex justify-between text-sm mb-1">
                        <span class="font-semibold text-gray-800 group-hover:underline">{{ $row['label'] }}</span>
                        <span class="text-gray-600">{{ $row['votes'] }} · {{ $row['percentage'] }}%</span>
                    </div>
                    <div class="h-3 rounded-full bg-gray-100 overflow-hidden">
                        <div class="h-full rounded-full" style="width: {{ $row['percentage'] }}%; background: {{ $color }}"></div>
                    </div>
                </a>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 p-4 border-b">
                <h2 class="font-bold text-gray-800">Who voted ({{ $shown->count() }})</h2>
                <div class="flex flex-wrap gap-1.5">
                    <a href="{{ route('admin.community-posts.poll-results', $post) }}"
                        class="text-xs font-semibold px-3 py-1.5 rounded-full {{ $filter === null ? 'bg-teal-700 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">All</a>
                    @foreach ($options as $i => $label)
                    <a href="{{ route('admin.community-posts.poll-results', [$post, 'option' => $i]) }}"
                        class="text-xs font-semibold px-3 py-1.5 rounded-full {{ $filter === $i ? 'bg-teal-700 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">{{ \Illuminate\Support\Str::limit($label, 24) }}</a>
                    @endforeach
                </div>
            </div>

            <div class="divide-y">
                @forelse ($shown as $vote)
                <div class="p-3 sm:px-4 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-800">{{ $vote->user?->name ?? 'Deleted member' }}</p>
                        <p class="text-xs text-gray-500">{{ $vote->user?->email }}</p>
                    </div>
                    <div class="text-right">
                        <span class="inline-block text-xs font-semibold px-2.5 py-1 rounded-full text-white" style="background: {{ $colors[$vote->option_index % count($colors)] }}">{{ $options->get($vote->option_index, '?') }}</span>
                        <p class="text-[11px] text-gray-400 mt-0.5">{{ $vote->updated_at?->timezone('Asia/Karachi')->format('d M Y, g:i a') }}</p>
                    </div>
                </div>
                @empty
                <p class="p-6 text-center text-gray-400">No votes yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-admin-layout>
