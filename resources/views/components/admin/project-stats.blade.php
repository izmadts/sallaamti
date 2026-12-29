{{-- Number cards on top of a project's admin page (owner, 29 Dec 2026).
     <x-admin.project-stats project="quran" />  (see App\Support\ProjectStats) --}}
@props(['project', 'title' => true])
@php
    $cards = \App\Support\ProjectStats::cards($project);
    $tones = [
        'teal' => 'from-teal-500 to-teal-600',
        'blue' => 'from-sky-500 to-blue-600',
        'purple' => 'from-violet-500 to-purple-600',
        'amber' => 'from-amber-400 to-orange-500',
        'green' => 'from-emerald-500 to-green-600',
        'pink' => 'from-pink-500 to-rose-600',
        'red' => 'from-red-500 to-red-600',
        'gray' => 'from-slate-500 to-slate-600',
    ];
@endphp
@if ($cards)
    <div {{ $attributes->merge(['class' => 'space-y-2']) }}>
        @if ($title)
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-gray-700">{{ \App\Support\ProjectStats::PROJECTS[$project] }} · {{ __('db.at a glance') }}</h3>
                <span class="text-[11px] text-gray-400">{{ __('db.Updated every 5 minutes') }}</span>
            </div>
        @endif
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-3">
            @foreach ($cards as $card)
                @php
                    $tag = $card['url'] ? 'a' : 'div';
                    $gradient = $tones[$card['tone']] ?? $tones['gray'];
                @endphp
                <{{ $tag }} @if ($card['url']) href="{{ $card['url'] }}" @endif
                    class="block rounded-xl p-3 text-white shadow-sm bg-gradient-to-br {{ $gradient }} hover:-translate-y-0.5 hover:shadow-md transition">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-2xl font-extrabold leading-tight">{{ $card['value'] }}</p>
                        <span class="text-xl leading-none">{{ $card['icon'] }}</span>
                    </div>
                    <p class="text-xs font-semibold mt-1 opacity-95">{{ __('db.' . $card['label']) }}</p>
                    @if ($card['hint'])
                        <p class="text-[11px] opacity-80 mt-0.5 truncate">{{ $card['hint'] }}</p>
                    @endif
                </{{ $tag }}>
            @endforeach
        </div>
    </div>
@endif
