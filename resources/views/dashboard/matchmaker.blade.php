<x-matchmaker-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-lg sm:text-xl text-gray-800 leading-tight">{{ __('db.Assalamu Alaikum') }}, {{ \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name }}</h2>
        <p class="hidden sm:block text-sm text-gray-500">Your clients, proposals, and responses in one place.</p>
    </x-slot>

    <div class="max-w-6xl mx-auto space-y-6">

        {{-- Numbers for a period, like Google Analytics (29 Dec 2026). --}}
        <x-nc-overview />

        <a href="{{ route('guide.index') }}" class="rounded-xl p-4 flex items-center gap-3 bg-white border border-gray-200 hover:border-teal-300 hover:shadow-sm transition group">
            <span class="text-2xl">📘</span>
            <div class="flex-1">
                <p class="text-sm font-semibold text-gray-800 group-hover:text-teal-700">New here, or need a refresher? Read the full Nikah Counselor Guide</p>
                <p class="text-xs text-gray-500">Your role, every step from adding a client to sending proposals, and the security rules to follow — in English and اردو.</p>
            </div>
            <span class="text-teal-600 text-sm font-semibold">Open →</span>
        </a>

        {{-- Quick action buttons removed (owner, 29 Dec 2026): the same links are in the sidebar. --}}

        {{-- Headline numbers — trimmed from the previous 8-tile grid to the
             ones a counselor actually acts on day to day; everything else
             (profiles pool, contact requests, weekly interest) still lives
             on Browse/Contact Requests/Performance where it's actionable. --}}
        {{-- Headline numbers. Owner, 24 Dec 2026: tap a card and its clients
             open right below (first 25), each with call / WhatsApp and the
             one-step "Call done? Update" form, so Calls Due Today actually
             goes down as calls are made. The last card opened is remembered. --}}
        @php
            $cards = \App\Http\Controllers\DashboardController::ncPanelCards([
                'due' => $stats['follow_ups_due'], 'new' => $stats['new_leads'],
                'batches' => $stats['active_batches'], 'registered' => $stats['registered_leads'],
            ]);
        @endphp
        {{-- Bad Gateway fix (29 Dec 2026): a panel's clients load only when it
             is opened, instead of all four (100 cards) on every page load. --}}
        <div x-data="{
                panel: localStorage.getItem('mmDashPanel') ?? 'due', html: {}, failed: false,
                url: {{ Js::from(route('matchmaker.dashboard.panel', 'KEY')) }},
                init() { this.load(this.panel) },
                pick(key) { this.panel = this.panel === key ? 'none' : key; localStorage.setItem('mmDashPanel', this.panel); this.load(this.panel) },
                async load(key) {
                    if (! ['due', 'new', 'batches', 'registered'].includes(key) || this.html[key]) return;
                    this.failed = false;
                    try {
                        const r = await fetch(this.url.replace(/KEY$/, key), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } });
                        if (! r.ok) throw new Error(r.status);
                        this.html[key] = await r.text();
                    } catch (e) { this.failed = true }
                },
            }" class="space-y-4">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                @foreach ($cards as $key => $card)
                <button type="button" @click="pick('{{ $key }}')"
                    class="bg-white rounded-xl shadow-sm p-4 text-center border-t-4 hover:-translate-y-0.5 hover:shadow-md transition"
                    :class="panel === '{{ $key }}' ? 'ring-2 ring-offset-1' : ''"
                    style="border-color: {{ $card['color'] }}; --tw-ring-color: {{ $card['color'] }};">
                    <p class="text-2xl font-bold" style="color: {{ $card['color'] }};">{{ $card['count'] }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $card['label'] }}</p>
                    @if (!empty($card['hint']))<p class="text-[10px] text-gray-400 leading-tight">{{ $card['hint'] }}</p>@endif
                    <p class="text-[11px] mt-1 font-semibold" style="color: {{ $card['color'] }};" x-text="panel === '{{ $key }}' ? {{ Js::from('▲ ' . __('db.Hide')) }} : {{ Js::from('▼ ' . __('db.Show')) }}"></p>
                </button>
                @endforeach
            </div>

            @foreach ($cards as $key => $card)
            <div x-show="panel === '{{ $key }}'" x-cloak>
                <div x-show="! html['{{ $key }}'] && ! failed" class="bg-white rounded-xl shadow-sm p-5 border-l-4 text-sm text-gray-400 animate-pulse" style="border-color: {{ $card['color'] }};">⏳ {{ __('db.Loading…') }}</div>
                <div x-html="html['{{ $key }}'] ?? ''"></div>
            </div>
            @endforeach
            <div x-show="failed" x-cloak class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm flex items-center justify-between gap-3">
                <span>⚠️ {{ __('db.Could not load these clients. Check your internet and try again.') }}</span>
                <button type="button" @click="load(panel)" class="text-white bg-red-600 hover:bg-red-700 rounded-lg px-3 py-1.5 text-xs font-semibold">{{ __('db.Try again') }}</button>
            </div>
        </div>

        <div>
            {{-- Needs Your Attention — the reminder system: every open client,
                 grouped by whatever stage is blocking them next, computed
                 live from LeadJourney so it's never stale. --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="font-semibold text-gray-700 mb-1">🔔 Needs Your Attention</h3>
                <p class="text-xs text-gray-400 mb-3">Every open client, grouped by what's next for them.</p>

                @if ($attentionGroups->isEmpty())
                <p class="text-sm text-gray-400">Nothing needs attention right now — you're caught up.</p>
                @else
                <div class="space-y-4">
                    @foreach ($attentionGroups as $stageKey => $leads)
                    @php $stageMeta = \App\Support\LeadJourney::STAGES[$stageKey]; @endphp
                    <div>
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                            {{ $stageMeta['icon'] }} {{ $stageMeta['label'] }} <span class="text-gray-300">({{ $leads->count() }})</span>
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($leads->take(6) as $lead)
                            <a href="{{ route('matchmaker.clients.show', $lead) }}" class="text-xs bg-gray-50 hover:bg-gray-100 border border-gray-100 rounded-full px-3 py-1.5 text-gray-700 transition">
                                {{ $lead->name }}
                            </a>
                            @endforeach
                            @if ($leads->count() > 6)
                            <a href="{{ route('matchmaker.clients.index') }}" class="text-xs px-3 py-1.5 text-gray-400 hover:underline">+{{ $leads->count() - 6 }} more</a>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>

        </div>

        {{-- Recent activity --}}
        <div class="bg-white rounded-xl shadow-sm p-6">
            <h3 class="font-semibold text-gray-700 mb-3">🕓 Recent Activity</h3>
            @forelse ($recentActivity as $event)
            <div class="py-2.5 border-b last:border-0 flex justify-between items-center gap-3">
                <p class="text-sm text-gray-800">{{ $event->description }}</p>
                <p class="text-xs text-gray-400 whitespace-nowrap">{{ $event->created_at->diffForHumans() }}</p>
            </div>
            @empty
            <p class="text-sm text-gray-400">No activity logged yet.</p>
            @endforelse
        </div>

    </div>
</x-matchmaker-layout>
