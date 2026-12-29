@php
    $wallTabs = [
        ['admin.wall.index', '🤲', 'Posts', \App\Models\DuaRequest::where('status', 'pending')->count()],
        ['admin.wall.reports', '🚩', 'Reports', \App\Support\WallModeration::openReportsCount()],
        ['admin.wall.comments', '💬', 'Comments', \App\Models\Comment::where('status', 'pending')->count()],
    ];
@endphp
<div class="flex gap-2 overflow-x-auto pb-1">
    @foreach ($wallTabs as [$route, $icon, $label, $count])
        <a href="{{ route($route) }}"
           class="flex-shrink-0 inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold shadow-sm transition hover:-translate-y-0.5 {{ request()->routeIs($route) ? 'bg-teal-700 text-white' : 'bg-white text-gray-700' }}">
            <span>{{ $icon }}</span> {{ $label }}
            @if ($count > 0)
                <span class="text-xs font-bold px-1.5 py-0.5 rounded-full {{ request()->routeIs($route) ? 'bg-white text-teal-800' : 'bg-amber-400 text-amber-900' }}">{{ $count }}</span>
            @endif
        </a>
    @endforeach
</div>
