<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.challenges.index') }}" class="text-gray-400 hover:text-gray-600">Trends &amp; Challenges</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold" dir="auto">{{ $challenge->title_en ?: $challenge->title }}</span>
        </div>
    </x-slot>

    @php
        $max = max(1, $daily->max('total'));
        $today = \App\Models\Challenge::today();
    @endphp

    <div class="max-w-5xl space-y-4">
        <div class="bg-white rounded-xl shadow-sm p-5 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-bold text-gray-900" dir="auto">{{ $challenge->title }}</h1>
                @if ($challenge->title_en)<p class="text-gray-500">{{ $challenge->title_en }}</p>@endif
                <p class="text-xs text-gray-400 mt-1">
                    {{ $challenge->starts_on->format('d M Y') }} → {{ $challenge->ends_on?->format('d M Y') ?? 'no end date' }}
                    · {{ $challenge->target_days }} days
                    · {{ $challenge->window() ? 'tick '.$challenge->window()[0].'–'.$challenge->window()[1] : 'tick any time' }}
                    · {{ $challenge->is_published ? 'Published' : 'Draft' }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('challenges.manage')
                <a href="{{ route('admin.challenges.edit', $challenge) }}" class="text-sm font-semibold px-4 py-2 rounded-lg bg-amber-100 text-amber-800 hover:-translate-y-0.5 transition">✏️ Edit</a>
                <form method="POST" action="{{ route('admin.challenges.toggle', $challenge) }}">
                    @csrf
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg hover:-translate-y-0.5 transition {{ $challenge->is_published ? 'bg-orange-100 text-orange-700' : 'bg-green-600 text-white' }}">
                        {{ $challenge->is_published ? 'Unpublish' : 'Publish' }}
                    </button>
                </form>
                @endcan
                <a href="{{ route('challenges.show', $challenge) }}" target="_blank" class="text-sm font-semibold px-4 py-2 rounded-lg bg-gray-100 text-gray-700 hover:-translate-y-0.5 transition">↗ Public page</a>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            @foreach ([
                ['Joined', $stats['joined'], 'bg-teal-600'],
                ['Ticked today', $stats['today'], 'bg-amber-500'],
                ['On a streak', $stats['on_streak'], 'bg-rose-500'],
                ['Completed', $stats['completed'], 'bg-green-600'],
                ['All ticks', $stats['checkins'], 'bg-indigo-500'],
            ] as [$label, $value, $bg])
            <div class="{{ $bg }} text-white rounded-xl p-4 shadow-sm hover:-translate-y-0.5 transition">
                <p class="text-2xl font-bold">{{ number_format($value) }}</p>
                <p class="text-xs opacity-90">{{ $label }}</p>
            </div>
            @endforeach
        </div>

        <div class="bg-white rounded-xl shadow-sm p-5">
            <h2 class="font-bold text-gray-800 mb-3">Ticks per day (last 14 days)</h2>
            <div class="flex items-end gap-1.5 h-40">
                @foreach ($daily as $d)
                <div class="flex-1 flex flex-col items-center justify-end h-full" title="{{ $d['label'] }}: {{ $d['total'] }}">
                    <span class="text-[10px] text-gray-500 mb-0.5">{{ $d['total'] ?: '' }}</span>
                    <div class="w-full rounded-t bg-teal-500" style="height: {{ max(2, round($d['total'] / $max * 100)) }}%"></div>
                    <span class="text-[9px] text-gray-400 mt-1 whitespace-nowrap">{{ \Illuminate\Support\Str::before($d['label'], ' ') }}</span>
                </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm">
            <div class="p-4 border-b flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-bold text-gray-800">Participants ({{ $participants->total() }})</h2>
                @if ($challenge->is_worship)
                <p class="text-xs text-amber-700 bg-amber-50 px-3 py-1 rounded-full">🕌 Worship challenge: members are told their own count is private. Keep this list to the admin team.</p>
                @endif
            </div>
            <div class="divide-y">
                @forelse ($participants as $p)
                @php
                    $tickedToday = $p->checkedInOn($today);
                    $progress = min(100, (int) round($p->days_done / max(1, $challenge->target_days) * 100));
                @endphp
                <div class="p-3 sm:px-4 flex flex-wrap items-center gap-3">
                    <div class="flex-1 min-w-[160px]">
                        <p class="font-medium text-gray-800">
                            {{ $p->user?->name ?? 'Deleted member' }}
                            @if ($p->completed_at)<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-700">✅ Completed</span>@endif
                            @if ($tickedToday)<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">Ticked today</span>@endif
                        </p>
                        <p class="text-xs text-gray-400">Joined {{ $p->joined_at?->timezone(\App\Models\Challenge::TZ)->format('d M Y') }} · {{ $p->source }}</p>
                    </div>
                    <div class="w-full sm:w-56">
                        <div class="flex justify-between text-xs text-gray-600 mb-1">
                            <span>{{ $p->days_done }} / {{ $challenge->target_days }} days</span>
                            <span>🔥 {{ $p->current_streak }} · best {{ $p->best_streak }}</span>
                        </div>
                        <div class="h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-full bg-teal-500 rounded-full" style="width: {{ $progress }}%"></div></div>
                        <p class="text-[11px] text-gray-400 mt-0.5">Last tick: {{ $p->last_checkin_on?->format('d M Y') ?? '—' }}</p>
                    </div>
                </div>
                @empty
                <p class="p-6 text-center text-gray-400">Nobody has joined yet.</p>
                @endforelse
            </div>
            @if ($participants->hasPages())
            <div class="p-4 border-t">{{ $participants->links() }}</div>
            @endif
        </div>
    </div>
</x-admin-layout>
