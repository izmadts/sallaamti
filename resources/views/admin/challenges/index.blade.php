<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.dashboard') }}" class="text-gray-400 hover:text-gray-600">Dashboard</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">Trends &amp; Challenges</span>
        </div>
    </x-slot>

    <div class="max-w-5xl space-y-4">
        <x-admin.project-stats project="challenges" />
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-500">Members join a challenge, tick it once a day and keep a streak. Only totals are public.</p>
            @can('challenges.manage')
            <a href="{{ route('admin.challenges.create') }}"
                class="inline-flex items-center gap-1 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm hover:-translate-y-0.5 hover:shadow transition" style="background:#0d6b6b">
                + New challenge
            </a>
            @endcan
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            @forelse ($challenges as $c)
            @php
                $ended = $c->hasEnded();
                $started = $c->hasStarted();
                [$stateLabel, $stateClass] = ! $c->is_published
                    ? ['Draft', 'bg-gray-100 text-gray-600']
                    : ($ended ? ['Ended', 'bg-slate-200 text-slate-700'] : ($started ? ['Live', 'bg-green-100 text-green-700'] : ['Starts '.$c->starts_on->format('d M'), 'bg-blue-100 text-blue-700']));
            @endphp
            <div class="bg-white rounded-xl shadow-sm overflow-hidden flex flex-col hover:-translate-y-0.5 hover:shadow-md transition">
                <a href="{{ route('admin.challenges.show', $c) }}" class="block h-28 bg-gradient-to-br from-teal-600 to-emerald-500 relative">
                    @if ($c->coverUrl())
                    <img src="{{ $c->coverUrl() }}" alt="" class="absolute inset-0 w-full h-full object-cover">
                    @endif
                    <span class="absolute top-2 left-2 text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $stateClass }}">{{ $stateLabel }}</span>
                    @if ($c->is_worship)
                    <span class="absolute top-2 right-2 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">🕌 Worship</span>
                    @endif
                </a>
                <div class="p-4 flex-1 flex flex-col">
                    <a href="{{ route('admin.challenges.show', $c) }}" class="font-bold text-gray-900 hover:underline" dir="auto">{{ $c->title }}</a>
                    @if ($c->title_en)<p class="text-sm text-gray-500">{{ $c->title_en }}</p>@endif
                    <p class="text-xs text-gray-400 mt-1">
                        {{ $c->starts_on->format('d M Y') }} → {{ $c->ends_on?->format('d M Y') ?? 'no end date' }} · {{ $c->target_days }} days · {{ \App\Http\Controllers\Admin\ChallengeController::CATEGORIES[$c->category] ?? ucfirst($c->category) }}
                    </p>
                    <div class="grid grid-cols-3 gap-2 mt-3 text-center">
                        <div class="rounded-lg bg-teal-50 py-2"><p class="text-lg font-bold text-teal-800">{{ $c->participants_count }}</p><p class="text-[11px] text-teal-700">Joined</p></div>
                        <div class="rounded-lg bg-amber-50 py-2"><p class="text-lg font-bold text-amber-800">{{ $c->today_count }}</p><p class="text-[11px] text-amber-700">Ticked today</p></div>
                        <div class="rounded-lg bg-green-50 py-2"><p class="text-lg font-bold text-green-800">{{ $c->completed_count }}</p><p class="text-[11px] text-green-700">Completed</p></div>
                    </div>
                    <div class="flex flex-wrap gap-2 mt-4 pt-3 border-t">
                        <a href="{{ route('admin.challenges.show', $c) }}" class="text-xs font-semibold px-3 py-1.5 rounded-full bg-teal-100 text-teal-800 hover:bg-teal-200">📊 Dashboard</a>
                        @can('challenges.manage')
                        <a href="{{ route('admin.challenges.edit', $c) }}" class="text-xs font-semibold px-3 py-1.5 rounded-full bg-amber-100 text-amber-800 hover:bg-amber-200">✏️ Edit</a>
                        <form method="POST" action="{{ route('admin.challenges.toggle', $c) }}">
                            @csrf
                            <button class="text-xs font-semibold px-3 py-1.5 rounded-full {{ $c->is_published ? 'bg-orange-100 text-orange-700 hover:bg-orange-200' : 'bg-green-600 text-white hover:bg-green-700' }}">
                                {{ $c->is_published ? 'Unpublish' : 'Publish' }}
                            </button>
                        </form>
                        @endcan
                        <a href="{{ route('challenges.show', $c) }}" target="_blank" class="text-xs font-semibold px-3 py-1.5 rounded-full bg-gray-100 text-gray-700 hover:bg-gray-200">↗ Public page</a>
                    </div>
                </div>
            </div>
            @empty
            <div class="sm:col-span-2 bg-white rounded-xl p-8 text-center text-gray-400">No challenges yet.</div>
            @endforelse
        </div>
    </div>
</x-admin-layout>
