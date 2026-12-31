<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.leads.index') }}" class="text-gray-400 hover:text-gray-600">Leads</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">📵 No WhatsApp Queue</span>
        </div>
    </x-slot>

    {{-- Owner, 30 Dec 2026: leads whose number has no WhatsApp (No WhatsApp now,
         or closed after being No WhatsApp). Tick them and give them to a CR / NC
         who will phone them (App\Support\NoWhatsappQueue). --}}
    @php
        $tabs = [
            'closed' => ['🔒 Closed (were No WhatsApp)', '#a21caf'],
            'open' => ['📵 No WhatsApp now', '#c026d3'],
            'all' => ['All', '#6b7280'],
        ];
    @endphp
    <div class="py-6" x-data="{ picked: [], all: false }">
        <div class="max-w-6xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">

            @if (session('status'))
            <div class="rounded-lg px-4 py-3 bg-green-50 text-green-800 text-sm font-semibold">✅ {{ session('status') }}</div>
            @endif
            @if (session('error'))
            <div class="rounded-lg px-4 py-3 bg-red-50 text-red-700 text-sm font-semibold">⚠️ {{ session('error') }}</div>
            @endif
            @if ($errors->any())
            <div class="rounded-lg px-4 py-3 bg-red-50 text-red-700 text-sm">
                @foreach ($errors->all() as $error)<p>⚠️ {{ $error }}</p>@endforeach
            </div>
            @endif

            <div class="rounded-xl p-4 text-white shadow-sm" style="background:linear-gradient(135deg,#a21caf,#7c3aed)">
                <p class="font-bold">These numbers have no WhatsApp, so the client needs a phone call.</p>
                <p class="text-sm opacity-90 mt-1">Closed leads come here only when a Nikah Counselor closed them. A lead closed by the admin or a CR stays closed for good.</p>
                <p class="text-sm opacity-90 mt-1">Tick leads, pick a CR / NC and press Give. A closed lead opens again as <strong>No WhatsApp</strong> on their list, with all its history and a call due tomorrow.</p>
            </div>

            {{-- Tabs --}}
            <div class="flex flex-wrap gap-2">
                @foreach ($tabs as $key => [$label, $color])
                <a href="{{ route('admin.leads.no-whatsapp.index', array_merge(request()->except(['part', 'page']), ['part' => $key])) }}"
                    class="px-4 py-2 rounded-full text-sm font-semibold shadow-sm transition hover:-translate-y-0.5 {{ $part === $key ? 'text-white' : 'bg-white text-gray-700 border border-gray-200' }}"
                    @if ($part === $key) style="background:{{ $color }}" @endif>
                    {{ $label }} <span class="ml-1 opacity-80">{{ $counts[$key] }}</span>
                </a>
                @endforeach
            </div>

            {{-- Filters --}}
            <form method="GET" class="bg-white rounded-xl shadow-sm p-3 grid grid-cols-1 sm:grid-cols-5 gap-2">
                <input type="hidden" name="part" value="{{ $part }}">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Name, phone, #id…" class="sm:col-span-2 border-gray-300 rounded-md text-sm">
                <select name="city" class="border-gray-300 rounded-md text-sm">
                    <option value="">All cities</option>
                    @foreach ($cities as $c)
                    <option value="{{ $c }}" @selected(request('city') === $c)>{{ $c }}</option>
                    @endforeach
                </select>
                <select name="interest" class="border-gray-300 rounded-md text-sm">
                    <option value="">Every project</option>
                    @foreach (\App\Models\Lead::INTERESTS as $k => $i)
                    <option value="{{ $k }}" @selected(request('interest') === $k)>{{ $i[0] }}</option>
                    @endforeach
                </select>
                <div class="flex gap-2">
                    <select name="holder" class="flex-1 border-gray-300 rounded-md text-sm">
                        <option value="">Anyone</option>
                        <option value="none" @selected(request('holder') === 'none')>Nobody has it</option>
                    </select>
                    <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition" style="background:#0d9488">🔍</button>
                </div>
            </form>

            {{-- Give to a CR / NC --}}
            <form method="POST" action="{{ route('admin.leads.no-whatsapp.assign') }}" id="nw-assign"
                class="bg-white rounded-xl shadow-sm border-l-4 p-3 flex flex-col sm:flex-row sm:items-center gap-2" style="border-color:#a21caf">
                @csrf
                <template x-for="id in picked" :key="id"><input type="hidden" name="lead_ids[]" :value="id"></template>
                <span class="text-sm font-semibold text-gray-700"><span x-text="picked.length"></span> ticked</span>
                <select name="counselor_id" required class="flex-1 border-gray-300 rounded-md text-sm">
                    <option value="">Give to which CR / NC?</option>
                    @foreach ($counselors as $c)
                    <option value="{{ $c['id'] }}" @selected((string) old('counselor_id') === (string) $c['id'])>{{ $c['name'] }}{{ $c['is_cr'] ? ' · CR' : '' }} ({{ $c['open_leads'] }} open)</option>
                    @endforeach
                </select>
                <button type="submit" :disabled="picked.length === 0"
                    class="px-5 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition disabled:opacity-50 disabled:cursor-not-allowed" style="background:#a21caf">
                    📞 Give
                </button>
            </form>
            <p class="text-xs text-gray-500 -mt-2">Up to {{ \App\Support\NoWhatsappQueue::MAX_BATCH }} at a time. An open lead a counselor added for themselves stays theirs.</p>

            @if ($leads->isEmpty())
            <div class="bg-white rounded-xl shadow-sm p-8 text-center text-gray-500">🎉 No leads here.</div>
            @else
            <label class="flex items-center gap-2 text-sm text-gray-600 px-1">
                <input type="checkbox" x-model="all" class="rounded"
                    @change="picked = all ? @js($leads->pluck('id')->values()) : []">
                Tick all on this page ({{ $leads->count() }})
            </label>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach ($leads as $lead)
                <label class="bg-white rounded-xl shadow-sm p-3 flex gap-3 cursor-pointer border-2 transition hover:-translate-y-0.5"
                    :class="picked.includes({{ $lead->id }}) ? '' : 'border-transparent'"
                    :style="picked.includes({{ $lead->id }}) ? 'border-color:#c026d3' : ''">
                    <input type="checkbox" value="{{ $lead->id }}" x-model.number="picked" class="mt-1 rounded">
                    <div class="flex-1 min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.leads.show', $lead) }}" class="font-bold text-gray-800 hover:underline" @click.stop>#{{ $lead->id }} · {{ $lead->name }}</a>
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold" style="{{ $lead->displayStatusStyle() }}">{{ $lead->displayStatusLabel(true) }}</span>
                            @php $int = \App\Models\Lead::INTERESTS[$lead->interest ?? 'nikah'] ?? null; @endphp
                            @if ($int)
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold" style="background:{{ $int[1] }};color:{{ $int[2] }}">{{ $int[0] }}</span>
                            @endif
                        </div>
                        <div class="text-sm text-gray-700">📞 {{ $lead->phone ?: '—' }} @if ($lead->city) · 📍 {{ $lead->city }} @endif</div>
                        <div class="text-xs text-gray-500">
                            {{ $lead->assignedTo ? 'With ' . $lead->assignedTo->name : $lead->holderLabel('Nobody has it') }}
                            @if ($lead->status_changed_at) · status since {{ $lead->status_changed_at->format('d M Y') }} @endif
                        </div>
                    </div>
                </label>
                @endforeach
            </div>

            <div>{{ $leads->links() }}</div>
            @endif
        </div>
    </div>
</x-admin-layout>
