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

        {{-- Quick actions --}}
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('matchmaker.clients.create') }}" class="text-white text-sm font-semibold px-4 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-plum);">➕ Add Client</a>
            <a href="{{ route('matchmaker.clients.create', ['profile' => 1]) }}" class="text-white text-sm font-semibold px-4 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: #be185d;">💍 {{ __('db.New Nikah Profile') }}</a>
            <a href="{{ route('matchmaker.clients.index') }}" class="text-white text-sm font-semibold px-4 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-plum-dark);">🗂️ My Clients</a>
            @if (\App\Support\ClientCandidatePool::bypasses())
            <a href="{{ route('matchmaker.nikah.index') }}" class="text-white text-sm font-semibold px-4 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-gold);">🔎 Browse Nikah Profiles</a>
            @endif
            <a href="{{ route('matchmaker.nikah.requests') }}" class="text-gray-700 text-sm font-semibold px-4 py-2.5 rounded-lg border border-gray-300 hover:bg-gray-50 transition">📨 My Contact Requests</a>
        </div>

        {{-- Headline numbers — trimmed from the previous 8-tile grid to the
             ones a counselor actually acts on day to day; everything else
             (profiles pool, contact requests, weekly interest) still lives
             on Browse/Contact Requests/Performance where it's actionable. --}}
        {{-- Headline numbers. Owner, 24 Dec 2026: tap a card and its clients
             open right below (first 25), each with call / WhatsApp and the
             one-step "Call done? Update" form, so Calls Due Today actually
             goes down as calls are made. The last card opened is remembered. --}}
        @php
            $cards = [
                'due' => ['count' => $stats['follow_ups_due'], 'label' => '📞 ' . __('db.Calls Due Today'), 'color' => '#dc2626', 'all' => route('matchmaker.clients.index', ['due' => 1]), 'empty' => __("db.Nothing due — you're caught up.")],
                'new' => ['count' => $stats['new_leads'], 'label' => '🆕 ' . __('db.New Leads'), 'color' => '#2563eb', 'all' => route('matchmaker.clients.index', ['status' => 'new']), 'empty' => __('db.No new leads right now.')],
                'batches' => ['count' => $stats['active_batches'], 'label' => '💌 ' . __('db.Active Proposal Batches'), 'color' => '#9d174d', 'all' => route('matchmaker.clients.index', ['active_batches' => 1]), 'empty' => __('db.No proposal batch is waiting on a client.')],
                'registered' => ['count' => $stats['registered_leads'], 'label' => '✅ ' . __('db.Registered Clients'), 'color' => '#16a34a', 'all' => route('matchmaker.clients.index', ['registered' => 1]), 'empty' => __('db.No registered clients yet.'), 'hint' => __('db.Account made: Account Created, Payment Pending, Verified')],
            ];
        @endphp
        <div x-data="{ panel: localStorage.getItem('mmDashPanel') ?? 'due', pick(key) { this.panel = this.panel === key ? 'none' : key; localStorage.setItem('mmDashPanel', this.panel); } }" class="space-y-4">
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
            <div x-show="panel === '{{ $key }}'" x-cloak class="bg-white rounded-xl shadow-sm p-5 border-l-4" style="border-color: {{ $card['color'] }};">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <h3 class="font-semibold text-gray-700">{{ $card['label'] }} <span class="text-gray-400 font-normal">({{ $card['count'] }})</span></h3>
                    <a href="{{ $card['all'] }}" class="text-sm font-semibold hover:underline" style="color: {{ $card['color'] }};">{{ __('db.See all') }} →</a>
                </div>
                @if ($key === 'due' && $card['count'] > 0)
                <p class="text-xs text-gray-500 mb-3">{{ __("db.After each call press \"Call done? Update\": choose what happened and the next call date. The client leaves today's list. Closed removes them for good.") }}</p>
                @endif
                <div class="divide-y divide-gray-100">
                    @forelse ($panels[$key] as $lead)
                    <div class="py-3">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('matchmaker.clients.show', $lead) }}" class="font-medium text-gray-800 hover:underline">{{ $lead->name }}</a>
                                <span class="ml-1 text-[11px] px-2 py-0.5 rounded-full font-semibold" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status, true) }}</span>
                                <p class="text-xs text-gray-500 mt-1">@if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else{{ $lead->email ?: '—' }}@endif</p>
                            </div>
                            <div class="text-right text-xs">
                                <p class="mb-1"><x-follow-up-date :lead="$lead" /></p>
                                <a href="{{ route('matchmaker.clients.show', $lead) }}" class="hover:underline" style="color: var(--mm-plum);">{{ __('db.Open') }} →</a>
                            </div>
                        </div>
                        @if (in_array($key, ['due', 'new'], true))
                        <x-lead-quick-update :lead="$lead" />
                        @endif
                    </div>
                    @empty
                    <p class="text-sm text-gray-400 py-2">{{ $card['empty'] }}</p>
                    @endforelse
                </div>
                @if ($card['count'] > $panels[$key]->count())
                <a href="{{ $card['all'] }}" class="mt-3 block text-center text-sm font-semibold text-white rounded-lg py-2 hover:opacity-90 transition" style="background: {{ $card['color'] }};">{{ __('db.See all :count', ['count' => $card['count']]) }} →</a>
                @endif
            </div>
            @endforeach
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
