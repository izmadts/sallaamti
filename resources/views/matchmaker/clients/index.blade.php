<x-matchmaker-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('db.My Clients') }}</h2>
                <p class="text-sm text-gray-500">{{ $canManageTeam ? __('db.Everyone across the team — filter by Nikah Counselor below.') : __('db.Everyone currently assigned to you.') }}</p>
            </div>
            @php
                $myReopenPending = \App\Models\LeadReopenRequest::pending()->where('requested_by', auth()->id())->count();
            @endphp
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('matchmaker.reopen-requests') }}" class="text-sm font-semibold px-4 py-2 rounded-lg hover:-translate-y-0.5 transition shadow-sm whitespace-nowrap bg-amber-500 text-white hover:opacity-90">
                    🔓 {{ __('db.My reopen requests') }}@if ($myReopenPending) <span class="ml-1 bg-white text-amber-700 rounded-full px-2 text-xs">{{ $myReopenPending }}</span>@endif
                </a>
                <a href="{{ route('matchmaker.clients.create', ['profile' => 1]) }}" class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm whitespace-nowrap" style="background:#be185d">💍 {{ __('db.New Nikah Profile') }}</a>
                <a href="{{ route('matchmaker.clients.create') }}" class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm whitespace-nowrap" style="background:#0d6b6b">+ {{ __('db.Add Client') }}</a>
            </div>
        </div>
    </x-slot>

    {{-- Owner, 29 Dec 2026: the same page as Admin > Leads (cards, chips,
         filters, columns), on the counselor's / CR's own clients, without the
         admin's own actions (bulk assign etc.). --}}
    <div class="max-w-6xl mx-auto space-y-6">

        {{-- Owner, 28 Dec 2026: today's own figures, apart from the all-time counts. --}}
        @if ($todaySummary)
        <div>
            <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">📅 {{ __('db.Today') }}</p>
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                <a href="{{ route('matchmaker.clients.index', ['today' => 'assigned']) }}" class="block rounded-xl shadow-sm p-3 text-center text-white bg-indigo-500 hover:-translate-y-0.5 hover:shadow transition{{ request('today') === 'assigned' ? ' ring-4 ring-indigo-200' : '' }}">
                    <p class="text-2xl font-bold">{{ $stats['today_assigned'] }}</p>
                    <p class="text-xs opacity-90">📥 {{ __('db.Given today') }}</p>
                </a>
                <a href="{{ route('matchmaker.clients.index', ['today' => 'changed']) }}" class="block rounded-xl shadow-sm p-3 text-center text-white bg-cyan-600 hover:-translate-y-0.5 hover:shadow transition{{ request('today') === 'changed' ? ' ring-4 ring-cyan-200' : '' }}">
                    <p class="text-2xl font-bold">{{ $stats['today_changed'] }}</p>
                    <p class="text-xs opacity-90">🔄 {{ __('db.Changed today') }}</p>
                </a>
                <div class="rounded-xl shadow-sm p-3 text-center text-white bg-sky-500">
                    <p class="text-2xl font-bold">{{ $todaySummary['leads_touched'] }}</p>
                    <p class="text-xs opacity-90">👆 {{ __('db.Leads touched today') }}</p>
                </div>
                <div class="rounded-xl shadow-sm p-3 text-center text-white bg-emerald-600">
                    <p class="text-2xl font-bold">{{ $todaySummary['verified_count'] }}<span class="text-base opacity-80">/{{ $todaySummary['target'] }}</span></p>
                    <p class="text-xs opacity-90">✅ {{ __('db.Verified today') }}</p>
                </div>
                <a href="{{ route('matchmaker.clients.index', ['due' => 1]) }}" class="block rounded-xl shadow-sm p-3 text-center text-white bg-rose-500 hover:-translate-y-0.5 hover:shadow transition">
                    <p class="text-2xl font-bold">{{ $todaySummary['follow_ups_due'] }}</p>
                    <p class="text-xs opacity-90">⏰ {{ __('db.Follow-ups left') }}</p>
                </a>
            </div>
        </div>
        @else
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('matchmaker.clients.index', ['today' => 'assigned']) }}" class="text-sm font-semibold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5 {{ request('today') === 'assigned' ? 'bg-indigo-600 text-white shadow' : 'bg-indigo-100 text-indigo-800 hover:bg-indigo-200' }}">📥 {{ __('db.Given today') }} ({{ $stats['today_assigned'] }})</a>
            <a href="{{ route('matchmaker.clients.index', ['today' => 'changed']) }}" class="text-sm font-semibold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5 {{ request('today') === 'changed' ? 'bg-sky-600 text-white shadow' : 'bg-sky-100 text-sky-800 hover:bg-sky-200' }}">🔄 {{ __('db.Changed today') }} ({{ $stats['today_changed'] }})</a>
        </div>
        @endif

        {{-- How to work a lead: the admin's guide, for the counselor. --}}
        <details class="rounded-xl border border-teal-200 bg-teal-50 shadow-sm group">
            <summary class="cursor-pointer select-none px-4 py-3 font-semibold text-teal-900 flex items-center justify-between">
                <span>🧭 {{ __('db.How to work a lead: the steps') }}</span>
                <span class="text-xs text-teal-700 group-open:hidden">{{ __('db.Tap to open') }}</span>
            </summary>
            <div class="px-4 pb-4 text-sm text-gray-700">
                <ol class="space-y-2 list-none">
                    <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                        <span>{{ __('db.New: the office gave you this client. Call or WhatsApp them the same day.') }}</span></li>
                    <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                        <span>{{ __('db.After the call: no answer or call again later → Follow-up (with the next call date). Wrong number or not interested → Closed (write the reason; the admin approves it).') }}</span></li>
                    <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-cyan-600 text-white text-xs font-bold flex items-center justify-center">3</span>
                        <span>{{ __('db.Automatic, do not set these by hand: Account Created → Profile · Payment Pending → Verified. Use 💍 Make profile to make the client\'s Nikah profile.') }}</span></li>
                    <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-red-600 text-white text-xs font-bold flex items-center justify-center">4</span>
                        <span>{{ __('db.Every day: open the red 📞 Calls Due Today card, call each one, then set a new date or change the status.') }}</span></li>
                </ol>
            </div>
        </details>

        {{-- "Lead for" cards, like the admin's: tap one to see only it. --}}
        <div class="flex sm:grid sm:grid-cols-4 lg:grid-cols-7 gap-2 sm:gap-3 overflow-x-auto pb-1 -mx-1 px-1 snap-x">
            <a href="{{ route('matchmaker.clients.index', request()->except(['interest', 'page'])) }}"
               class="flex-shrink-0 min-w-[92px] snap-start rounded-lg shadow-sm p-2 sm:p-3 text-center bg-white hover:bg-gray-50 hover:-translate-y-0.5 transition {{ request()->filled('interest') ? '' : 'ring-2 ring-gray-700' }}">
                <p class="text-xl font-bold text-gray-800">{{ array_sum($interestCounts) }}</p>
                <p class="text-xs text-gray-500">{{ __('db.All leads') }}</p>
            </a>
            @foreach (\App\Models\Lead::INTERESTS as $value => [$label, $bg, $fg])
            <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['interest', 'page']), ['interest' => $value])) }}"
               class="flex-shrink-0 min-w-[92px] snap-start rounded-lg shadow-sm p-2 sm:p-3 text-center hover:opacity-90 hover:-translate-y-0.5 transition {{ request('interest') === $value ? 'ring-2 ring-gray-700' : '' }}"
               style="background: {{ $bg }}">
                <p class="text-xl font-bold" style="color: {{ $fg }}">{{ $interestCounts[$value] ?? 0 }}</p>
                <p class="text-xs" style="color: {{ $fg }}">{{ __('db.' . $label) }}</p>
            </a>
            @endforeach
        </div>
        @if (collect(request()->except(['page', 'sort']))->filter(fn ($v) => filled($v))->isNotEmpty())
            <p class="text-xs text-gray-500 -mt-3">{{ __('db.Numbers below follow the filters you picked.') }} <a href="{{ route('matchmaker.clients.index') }}" class="text-teal-700 underline">{{ __('db.Clear filters') }}</a></p>
        @endif

        {{-- One card per status (desktop; phones use the chips below). --}}
        <div class="hidden sm:grid grid-cols-2 sm:grid-cols-5 gap-3">
            @foreach (\App\Models\Lead::STATUSES as $key => $st)
            <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['status', 'registered', 'due', 'page']), ['status' => [$key]])) }}" class="bg-white rounded-lg shadow-sm p-3 text-center hover:bg-gray-50 hover:-translate-y-0.5 transition {{ $statuses === [$key] ? 'ring-2 ring-gray-700' : '' }}">
                <p class="text-xl font-bold" style="color:{{ $st['fg'] === '#ffffff' ? $st['bg'] : $st['fg'] }}">{{ $stats['by_status'][$key] ?? 0 }}</p>
                <p class="text-xs text-gray-500">{{ \App\Models\Lead::statusLabel($key, true) }}</p>
            </a>
            @endforeach
            <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['status', 'registered', 'page']), ['registered' => 1])) }}" class="bg-white rounded-lg shadow-sm p-3 text-center hover:bg-gray-50 hover:-translate-y-0.5 transition {{ request()->boolean('registered') ? 'ring-2 ring-green-400' : '' }}">
                <p class="text-xl font-bold text-green-600">{{ $stats['registered'] }}</p>
                <p class="text-xs text-gray-500">{{ __('db.Registered') }}</p>
                <p class="text-[10px] text-gray-400 leading-tight">{{ __('db.Account made: Account Created, Payment Pending, Verified') }}</p>
            </a>
            <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['due', 'page']), ['due' => 1])) }}" class="bg-white rounded-lg shadow-sm p-3 text-center hover:bg-gray-50 hover:-translate-y-0.5 transition {{ request()->boolean('due') ? 'ring-2 ring-red-300' : '' }}">
                <p class="text-xl font-bold text-red-600">{{ $stats['follow_ups_due'] }}</p>
                <p class="text-xs text-gray-500">📞 {{ __('db.Calls Due Today') }}</p>
                <p class="text-[10px] text-gray-400 leading-tight">{{ __('db.follow-up date today or earlier, any status') }}</p>
            </a>
            <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['page']), ['active_batches' => 1])) }}" class="bg-white rounded-lg shadow-sm p-3 text-center hover:bg-gray-50 hover:-translate-y-0.5 transition {{ request()->boolean('active_batches') ? 'ring-2 ring-indigo-300' : '' }}">
                <p class="text-xl font-bold text-indigo-600">📤</p>
                <p class="text-xs text-gray-500">{{ __('db.Proposals out') }}</p>
            </a>
            <div class="bg-white rounded-lg shadow-sm p-3 text-center">
                <p class="text-xl font-bold text-pink-600">{{ $stats['payment_due'] }}</p>
                <p class="text-xs text-gray-500">{{ __('db.Package Payment Due') }}</p>
            </div>
        </div>

        {{-- Status chips: colour per status, count, one tap = only that status. --}}
        @php $cardFilterOn = request()->boolean('registered') || request()->boolean('due'); @endphp
        <div class="bg-white p-2 sm:p-3 rounded-lg shadow-sm">
            <div class="flex flex-nowrap sm:flex-wrap gap-2 overflow-x-auto pb-1">
                <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['due', 'page']), ['due' => 1])) }}"
                   class="sm:hidden flex-shrink-0 whitespace-nowrap text-xs font-bold px-3 py-2 rounded-full bg-red-50 text-red-700 border-2 {{ request()->boolean('due') ? 'border-red-600' : 'border-transparent' }}">📞 {{ __('db.Calls today') }} · {{ $stats['follow_ups_due'] }}</a>
                <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['status', 'registered', 'page']), ['registered' => 1])) }}"
                   class="sm:hidden flex-shrink-0 whitespace-nowrap text-xs font-bold px-3 py-2 rounded-full bg-green-50 text-green-700 border-2 {{ request()->boolean('registered') ? 'border-green-600' : 'border-transparent' }}">✅ {{ __('db.Registered') }} · {{ $stats['registered'] }}</a>
                <a href="{{ route('matchmaker.clients.index', request()->except(['status', 'registered', 'due', 'page'])) }}"
                   class="flex-shrink-0 whitespace-nowrap text-xs font-semibold px-3 py-2 sm:py-1.5 rounded-full border-2 hover:-translate-y-0.5 transition {{ empty($statuses) && ! $cardFilterOn ? 'border-gray-700' : 'border-gray-200' }}"
                   style="background:#ffffff;color:#1f2937">{{ __('db.All') }} · {{ $stats['all'] }}</a>
                @foreach (\App\Models\Lead::STATUSES as $value => $st)
                <a href="{{ route('matchmaker.clients.index', array_merge(request()->except(['status', 'registered', 'page']), ['status' => [$value]])) }}"
                   class="flex-shrink-0 whitespace-nowrap text-xs font-semibold px-3 py-2 sm:py-1.5 rounded-full border-2 hover:-translate-y-0.5 transition {{ in_array($value, $statuses, true) ? '' : 'border-transparent' }}"
                   style="{{ \App\Models\Lead::statusStyle($value) }};{{ in_array($value, $statuses, true) ? 'border-color:#111827' : '' }}"
                   title="{{ $st['auto'] ? __('db.System sets this automatically from the account/profile') : __('db.Set by you') }}">
                    {{ \App\Models\Lead::statusLabel($value, true) }} · {{ $stats['by_status'][$value] ?? 0 }}
                </a>
                @endforeach
            </div>
        </div>

        @php $hasFilters = collect(request()->except(['page', 'sort', 'status', 'interest', 'due', 'registered', 'today']))->filter(fn ($v) => filled($v))->isNotEmpty(); @endphp
        <div x-data="{ f: window.innerWidth >= 768 || @js($hasFilters) }">
            <button type="button" @click="f = !f" class="md:hidden w-full flex items-center justify-between bg-white rounded-lg shadow-sm px-4 py-3 text-sm font-semibold text-gray-700">
                <span>🔎 {{ __('db.Search & filters') }} {{ $hasFilters ? '(' . __('db.on') . ')' : '' }}</span><span x-text="f ? '▲' : '▼'"></span>
            </button>
            <form x-show="f" x-cloak method="GET" class="bg-white p-4 rounded-lg shadow-sm flex flex-wrap gap-3 items-end mt-2 md:mt-0">
                {{-- Keep a card's filter while searching. --}}
                @foreach (['due', 'registered', 'active_batches'] as $cardFilter)
                @if (request()->boolean($cardFilter))<input type="hidden" name="{{ $cardFilter }}" value="1">@endif
                @endforeach
                @if (in_array(request('today'), ['assigned', 'changed'], true))<input type="hidden" name="today" value="{{ request('today') }}">@endif
                @foreach (['metric', 'range', 'from', 'to'] as $keep)
                @if (request()->filled($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
                @endforeach
                <div>
                    <label class="text-xs text-gray-500">{{ __('db.Search (name, phone, email)') }}</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="border-gray-300 rounded text-sm block w-56">
                </div>
                <details class="relative" {{ count($statuses) > 1 ? 'open' : '' }}>
                    <summary class="text-xs text-gray-500 cursor-pointer select-none">{{ __('db.Status') }} ({{ $statuses ? count($statuses) . ' ' . __('db.selected') : __('db.All') }}) ▾</summary>
                    <div class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1 bg-white border border-gray-200 rounded p-2">
                        @foreach (\App\Models\Lead::statusOptions(true) as $value => $label)
                        <label class="flex items-center gap-1.5 text-xs">
                            <input type="checkbox" name="status[]" value="{{ $value }}" {{ in_array($value, $statuses, true) ? 'checked' : '' }} class="rounded">
                            <span class="px-1.5 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($value) }}">{{ $label }}</span>
                        </label>
                        @endforeach
                    </div>
                </details>
                <div>
                    <label class="text-xs text-gray-500">{{ __('db.Sort') }}</label>
                    <select name="sort" class="border-gray-300 rounded text-sm block">
                        <option value="priority" {{ $sort === 'priority' ? 'selected' : '' }}>{{ __('db.Call date (most urgent first)') }}</option>
                        <option value="newest" {{ $sort === 'newest' ? 'selected' : '' }}>{{ __('db.Newest added') }}</option>
                        <option value="follow_up" {{ $sort === 'follow_up' ? 'selected' : '' }}>{{ __('db.Follow-up date') }}</option>
                    </select>
                </div>
                <div class="w-full sm:w-auto">
                    <label class="text-xs text-gray-500">{{ __('db.City') }}</label>
                    <select name="city" class="border-gray-300 rounded text-sm block w-full sm:w-56 max-w-full">
                        <option value="">{{ __('db.All Cities') }}</option>
                        @foreach ($cities as $c)
                        <option value="{{ $c->city }}" {{ request('city') === $c->city ? 'selected' : '' }}>{{ \Illuminate\Support\Str::limit($c->city, 28) }} ({{ $c->total }})</option>
                        @endforeach
                    </select>
                </div>
                @if ($canManageTeam)
                <div>
                    <label class="text-xs text-gray-500">{{ __('db.Nikah Counselor') }}</label>
                    <select name="assigned_to" class="border-gray-300 rounded text-sm block">
                        <option value="">{{ __('db.Everyone') }}</option>
                        <option value="none" {{ request('assigned_to') === 'none' ? 'selected' : '' }}>{{ __('db.Unassigned') }}</option>
                        @foreach ($matchmakers as $mm)
                        <option value="{{ $mm->id }}" {{ (string) request('assigned_to') === (string) $mm->id ? 'selected' : '' }}>{{ $mm->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div>
                    <label class="text-xs text-gray-500">{{ __('db.Lead for') }}</label>
                    <select name="interest" class="border-gray-300 rounded text-sm block">
                        <option value="">{{ __('db.All') }}</option>
                        @foreach (\App\Models\Lead::INTERESTS as $value => $i)
                        <option value="{{ $value }}" {{ request('interest') === $value ? 'selected' : '' }}>{{ __('db.' . $i[0]) }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="bg-gray-800 text-white text-sm px-4 py-2 rounded hover:-translate-y-0.5 transition">{{ __('db.Filter') }}</button>
                <a href="{{ route('matchmaker.clients.index') }}" class="text-sm text-gray-500 px-2">{{ __('db.Reset') }}</a>
            </form>
        </div>

        {{-- Which list this is, and how many (29 Dec 2026). --}}
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-bold text-gray-700">🗂️ {{ __('db.:n clients', ['n' => $clients->total()]) }}</span>
            @if ($metricFilter)
            <span class="text-sm font-semibold px-3 py-1 rounded-full text-white" style="background: var(--mm-plum);">{{ $metricFilter['label'] }} · {{ $metricFilter['range_label'] }} ({{ \Illuminate\Support\Carbon::parse($metricFilter['from_date'])->format('d M') }}@if ($metricFilter['from_date'] !== $metricFilter['to_date']) – {{ \Illuminate\Support\Carbon::parse($metricFilter['to_date'])->format('d M') }}@endif)</span>
            <a href="{{ route('matchmaker.clients.index') }}" class="text-sm text-gray-500 hover:underline">✕ {{ __('db.Clear') }}</a>
            <span class="w-full text-xs text-gray-500">{{ __('db.Only clients still with you are listed; closed or moved ones are counted on the dashboard but not shown.') }}</span>
            @endif
        </div>

        {{-- Phones: one card per client, like the admin's. --}}
        <div class="md:hidden space-y-2">
            @forelse ($clients as $lead)
            @php
                $followUpDue = $lead->next_follow_up_at && $lead->next_follow_up_at->lte(today()) && ! in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES);
                $facts = $lead->cardFacts();
                $place = collect([$lead->city ? \Illuminate\Support\Str::limit($lead->city, 24) : null, $facts['who'], $lead->source ? ucfirst($lead->source) : null])->filter()->implode(' · ');
            @endphp
            <div class="bg-white rounded-xl shadow-sm p-3 {{ $followUpDue ? 'ring-1 ring-red-300 bg-red-50' : '' }}">
                <a href="{{ route('matchmaker.clients.show', $lead) }}" class="font-semibold text-gray-900 hover:underline">{{ $lead->name }}</a>
                <div class="flex flex-wrap gap-1 mt-1">
                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::interestStyle($lead->interest) }}">{{ __('db.' . \App\Models\Lead::interestLabel($lead->interest)) }}</span>
                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status, true) }}</span>
                    @if ($lead->package_payment_status === 'submitted')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-purple-100 text-purple-700">💵 {{ __('db.Payment Due') }}</span>@endif
                    @if ($facts['gender'])<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $facts['gender'] === 'Aurat' ? 'bg-pink-50 text-pink-700' : 'bg-sky-50 text-sky-700' }}">{{ $facts['gender'] }}</span>@endif
                    @if ($facts['fee'] === 'today')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-600 text-white">💵 Aaj fee</span>
                    @elseif ($facts['fee'] === 'week')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-800">💵 Is hafte fee</span>@endif
                </div>
                <x-lead-stage :lead="$lead" class="mt-2" />
                <div class="mt-2 text-sm text-gray-600">
                    @if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else{{ $lead->email ?: '—' }}@endif
                </div>
                @if ($place)<div class="mt-1 text-xs text-gray-600">📍 {{ $place }}</div>@endif
                <div class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-gray-500">
                    @if ($canManageTeam)<span>👤 {{ $lead->assignedTo?->name ?? __('db.Unassigned') }}</span>@endif
                    <x-follow-up-date :lead="$lead" />
                    @if ((int) $lead->follow_up_count > 0)<span class="{{ (int) $lead->follow_up_count >= 3 ? 'text-red-600 font-semibold' : '' }}">🔁 {{ (int) $lead->follow_up_count }}/3</span>@endif
                    <span>⭐ {{ $lead->shortlist_items_count }}</span>
                    <span>🕒 {{ $lead->created_at?->format('d M Y') }}</span>
                </div>
                @if ($facts['last_note'])<div class="mt-1 text-xs text-gray-500 italic truncate">📝 {{ \Illuminate\Support\Str::limit($facts['last_note'], 80) }}</div>@endif
                @unless (in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES, true))
                <x-lead-quick-update :lead="$lead" />
                @endunless
                <a href="{{ route('matchmaker.clients.show', $lead) }}" class="mt-3 block text-center text-sm font-semibold text-white rounded-lg py-2 hover:opacity-90 transition" style="background:#0d6b6b">{{ __('db.Open') }} →</a>
            </div>
            @empty
            <p class="bg-white rounded-xl p-6 text-center text-gray-400 text-sm">{{ __('db.No clients match your filters.') }} <a href="{{ route('matchmaker.clients.create') }}" class="hover:underline text-teal-700">{{ __('db.Add Client') }}</a></p>
            @endforelse
        </div>

        <div class="hidden md:block bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('db.Name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('db.Contact') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('db.Lead for · From') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('db.Status') }}</th>
                        @if ($canManageTeam)<th class="px-4 py-3 text-left">{{ __('db.Assigned') }}</th>@endif
                        <th class="px-4 py-3 text-left">{{ __('db.Follow-up') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('db.Package') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($clients as $lead)
                    @php
                        $followUpDue = $lead->next_follow_up_at && $lead->next_follow_up_at->lte(today()) && ! in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES);
                        $p = $lead->nikahProfile;
                    @endphp
                    <tr class="{{ $followUpDue ? 'bg-red-50 hover:bg-red-100' : 'hover:bg-gray-50' }} align-top">
                        <td class="px-4 py-3">
                            <a href="{{ route('matchmaker.clients.show', $lead) }}" class="font-medium text-gray-800 hover:text-teal-700 hover:underline">{{ $lead->name }}</a>
                            @if ($lead->isConverted())
                            <span class="text-xs text-green-600">✓ {{ __('db.Has profile') }}</span>
                            @if ($p)
                                @php $v = ['verified' => [__('db.Verified'), '#059669', '#ffffff'], 'rejected' => [__('db.Rejected'), '#fee2e2', '#b91c1c']][$p->verification_status] ?? [__('db.Pending'), '#fef3c7', '#92400e']; @endphp
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full ml-1" style="background:{{ $v[1] }};color:{{ $v[2] }}">{{ $v[0] }}</span>
                            @endif
                            @endif
                            <x-lead-stage :lead="$lead" class="mt-1.5" />
                            <x-lead-facts :lead="$lead" class="mt-1.5 max-w-md" />
                            @unless (in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES, true))
                            <x-lead-quick-update :lead="$lead" />
                            @endunless
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            @if ($lead->phone)
                            <x-phone-actions :phone="$lead->phone" :lead="$lead" />
                            @else
                            {{ $lead->email ?: '—' }}
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">
                            <span class="font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::interestStyle($lead->interest) }}">{{ __('db.' . \App\Models\Lead::interestLabel($lead->interest)) }}</span>
                            <span class="block mt-1">{{ \App\Models\Lead::originLabel($lead->origin) ?? '—' }} · <span class="capitalize">{{ $lead->source }}</span></span>
                            <span class="block text-gray-400">{{ $lead->created_at?->format('d M Y, g:i a') }}@if ($lead->createdBy) · {{ \Illuminate\Support\Str::limit($lead->createdBy->name, 18) }}@endif</span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="text-xs px-2 py-1 rounded-full font-semibold whitespace-nowrap" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status, true) }}</span>
                            {{-- The matchmaking journey, like the admin's. --}}
                            <div class="flex flex-wrap gap-1 mt-1">
                                @if ($lead->has_matched_proposal)
                                <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-pink-100 text-pink-700 font-semibold">💍 {{ __('db.Matched') }}</span>
                                @elseif ($lead->has_sent_batch)
                                <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-semibold">📤 {{ __('db.Proposal Sent') }}</span>
                                @elseif ($lead->has_participation_consent)
                                <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-teal-100 text-teal-700 font-semibold">✅ {{ __('db.Consent Given') }}</span>
                                @elseif ($lead->shortlist_items_count > 0)
                                <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 font-semibold">📝 {{ __('db.Shortlisted') }} ({{ $lead->shortlist_items_count }})</span>
                                @elseif ($lead->requirement_exists)
                                <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-gray-100 text-gray-600 font-semibold">📋 {{ __('db.Requirements Set') }}</span>
                                @endif
                            </div>
                        </td>
                        @if ($canManageTeam)<td class="px-4 py-3 text-gray-500">{{ $lead->assignedTo?->name ?? '—' }}</td>@endif
                        <td class="px-4 py-3 text-xs">
                            <x-follow-up-date :lead="$lead" />
                            @if ((int) $lead->follow_up_count > 0)<span class="block text-[10px] {{ (int) $lead->follow_up_count >= 3 ? 'text-red-600' : 'text-gray-400' }}">🔁 {{ (int) $lead->follow_up_count }}/3</span>@endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500">
                            {{ $lead->nikahPackage?->name ?? '—' }}
                            @if ($lead->package_payment_status === 'submitted')
                            <span class="block mt-1 text-purple-700 bg-purple-100 px-1.5 py-0.5 rounded-full text-[11px] font-semibold w-fit">💵 {{ __('db.Payment Due') }}</span>
                            @elseif ($lead->package_payment_status === 'rejected')
                            <span class="block mt-1 text-red-700 bg-red-100 px-1.5 py-0.5 rounded-full text-[11px] font-semibold w-fit">{{ __('db.Payment Rejected') }}</span>
                            @endif
                            @if ($lead->packageExpired())<span class="block text-red-600">{{ __('db.Expired') }}</span>@endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ $canManageTeam ? 7 : 6 }}" class="px-4 py-8 text-center text-gray-400">{{ __('db.No clients match your filters.') }}</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $clients->links() }}
    </div>
</x-matchmaker-layout>
