<x-matchmaker-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('db.My Clients') }}</h2>
        <p class="text-sm text-gray-500">{{ $canManageTeam ? __('db.Everyone across the team — filter by Nikah Counselor below.') : __('db.Everyone currently assigned to you.') }}</p>
    </x-slot>

    <div class="max-w-6xl mx-auto space-y-6">

        {{-- Owner, 28 Dec 2026: today's own figures, apart from the all-time counts. --}}
        @if ($todaySummary)
        <div>
            <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">📅 {{ __('db.Today') }}</p>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <a href="{{ route('matchmaker.clients.index', ['today' => 'assigned']) }}" class="block rounded-xl shadow-sm p-3 text-center text-white bg-indigo-500 hover:-translate-y-0.5 hover:shadow transition{{ request('today') === 'assigned' ? ' ring-4 ring-indigo-200' : '' }}">
                    <p class="text-2xl font-bold">{{ $stats['today_assigned'] }}</p>
                    <p class="text-xs opacity-90">📥 {{ __('db.Leads given today') }}</p>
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
        @endif

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('matchmaker.clients.index', ['today' => 'assigned']) }}" class="text-sm font-semibold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5 {{ request('today') === 'assigned' ? 'bg-indigo-600 text-white shadow' : 'bg-indigo-100 text-indigo-800 hover:bg-indigo-200' }}">📥 {{ __('db.Given today') }} ({{ $stats['today_assigned'] }})</a>
            <a href="{{ route('matchmaker.clients.index', ['today' => 'changed']) }}" class="text-sm font-semibold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5 {{ request('today') === 'changed' ? 'bg-sky-600 text-white shadow' : 'bg-sky-100 text-sky-800 hover:bg-sky-200' }}">🔄 {{ __('db.Changed today') }} ({{ $stats['today_changed'] }})</a>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 flex-1">
                {{-- Tap a card to see just those clients. --}}
                <a href="{{ route('matchmaker.clients.index', ['status' => 'new']) }}" class="block bg-white rounded-xl shadow-sm p-3 text-center border-t-4 border-blue-400 hover:-translate-y-0.5 hover:shadow transition">
                    <p class="text-xl font-bold text-blue-600">{{ $stats['new'] }}</p>
                    <p class="text-xs text-gray-500">{{ \App\Models\Lead::statusLabel('new', true) }}</p>
                </a>
                <a href="{{ route('matchmaker.clients.index', ['status' => 'contacted']) }}" class="block bg-white rounded-xl shadow-sm p-3 text-center border-t-4 border-amber-400 hover:-translate-y-0.5 hover:shadow transition">
                    <p class="text-xl font-bold text-amber-600">{{ $stats['contacted'] }}</p>
                    {{-- Key 'contacted' is the status shown as "Follow-up" (it said "Contacted" here). --}}
                    <p class="text-xs text-gray-500">{{ \App\Models\Lead::statusLabel('contacted', true) }}</p>
                </a>
                <a href="{{ route('matchmaker.clients.index', ['registered' => 1]) }}" class="block bg-white rounded-xl shadow-sm p-3 text-center border-t-4 border-green-400 hover:-translate-y-0.5 hover:shadow transition{{ request()->boolean('registered') ? ' ring-2 ring-green-400' : '' }}">
                    <p class="text-xl font-bold text-green-600">{{ $stats['registered'] }}</p>
                    <p class="text-xs text-gray-500">{{ __('db.Registered') }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">{{ __('db.Account made: Account Created, Payment Pending, Verified') }}</p>
                </a>
                <a href="{{ route('matchmaker.clients.index', ['due' => 1]) }}" class="block bg-white rounded-xl shadow-sm p-3 text-center border-t-4 border-red-400 hover:-translate-y-0.5 hover:shadow transition{{ request()->boolean('due') ? ' ring-2 ring-red-400' : '' }}">
                    <p class="text-xl font-bold text-red-600">{{ $stats['follow_ups_due'] }}</p>
                    <p class="text-xs text-gray-500">📞 {{ __('db.Calls Due Today') }}</p>
                </a>
            </div>
            @php
                $myReopenPending = \App\Models\LeadReopenRequest::pending()->where('requested_by', auth()->id())->count();
            @endphp
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('matchmaker.reopen-requests') }}" class="text-sm font-semibold px-4 py-2.5 rounded-lg hover:-translate-y-0.5 transition shadow-sm whitespace-nowrap bg-amber-500 text-white hover:opacity-90">
                    🔓 {{ __('db.My reopen requests') }}@if ($myReopenPending) <span class="ml-1 bg-white text-amber-700 rounded-full px-2 text-xs">{{ $myReopenPending }}</span>@endif
                </a>
                <a href="{{ route('matchmaker.clients.create') }}" class="text-white text-sm font-semibold px-4 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm whitespace-nowrap" style="background: var(--mm-plum);">➕ {{ __('db.Add Client') }}</a>
            </div>
        </div>

        {{-- Owner, 28 Dec 2026: the admin's status chips (colour, count, one tap
             = only that status), for counselors and customer service too. --}}
        <div class="bg-white p-2 sm:p-3 rounded-xl shadow-sm">
            <div class="flex flex-nowrap sm:flex-wrap gap-2 overflow-x-auto pb-1">
                <a href="{{ route('matchmaker.clients.index') }}"
                   class="flex-shrink-0 whitespace-nowrap text-xs font-semibold px-3 py-2 sm:py-1.5 rounded-full border-2 hover:-translate-y-0.5 transition {{ request()->hasAny(['status', 'registered', 'due', 'today', 'metric']) ? 'border-gray-200' : 'border-gray-700' }}"
                   style="background:#ffffff;color:#1f2937">{{ __('db.All') }} · {{ $stats['all'] ?? 0 }}</a>
                @foreach (\App\Models\Lead::statusOptions(true) as $value => $label)
                <a href="{{ route('matchmaker.clients.index', ['status' => $value]) }}"
                   class="flex-shrink-0 whitespace-nowrap text-xs font-semibold px-3 py-2 sm:py-1.5 rounded-full border-2 hover:-translate-y-0.5 transition {{ request('status') === $value ? '' : 'border-transparent' }}"
                   style="{{ \App\Models\Lead::statusStyle($value) }};{{ request('status') === $value ? 'border-color:#111827' : '' }}">
                    {{ $label }} · {{ $stats['by_status'][$value] ?? 0 }}
                </a>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm p-4">
            <form method="GET" class="flex flex-wrap gap-3 items-end">
                {{-- Keep a card's filter (Calls Due / Registered / Active batches) while searching. --}}
                @foreach (['due', 'registered', 'active_batches'] as $cardFilter)
                @if (request()->boolean($cardFilter))<input type="hidden" name="{{ $cardFilter }}" value="1">@endif
                @endforeach
                @if (in_array(request('today'), ['assigned', 'changed'], true))<input type="hidden" name="today" value="{{ request('today') }}">@endif
                @foreach (['metric', 'range', 'from', 'to'] as $keep)
                @if (request()->filled($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
                @endforeach
                <div>
                    <label class="text-xs font-semibold text-gray-500 block mb-1">{{ __('db.Status') }}</label>
                    <select name="status" class="border-gray-300 rounded-lg text-sm">
                        <option value="">{{ __('db.Any') }}</option>
                        @foreach (\App\Models\Lead::statusOptions(true) as $value => $label)
                        <option value="{{ $value }}" {{ request('status') === $value ? 'selected' : '' }}>{{ $label }} ({{ $stats['by_status'][$value] ?? 0 }})</option>
                        @endforeach
                    </select>
                </div>
                @if ($canManageTeam)
                <div>
                    <label class="text-xs font-semibold text-gray-500 block mb-1">{{ __('db.Nikah Counselor') }}</label>
                    <select name="assigned_to" class="border-gray-300 rounded-lg text-sm">
                        <option value="">{{ __('db.Everyone') }}</option>
                        @foreach ($matchmakers as $mm)
                        <option value="{{ $mm->id }}" {{ (string) request('assigned_to') === (string) $mm->id ? 'selected' : '' }}>{{ $mm->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div>
                    <label class="text-xs font-semibold text-gray-500 block mb-1">{{ __('db.Search') }}</label>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('db.Name, phone, email…') }}" class="border-gray-300 rounded-lg text-sm w-56">
                </div>
                <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90" style="background: var(--mm-plum);">{{ __('db.Filter') }}</button>
                <div>
                    <label class="text-xs font-semibold text-gray-500 block mb-1">{{ __('db.Sort') }}</label>
                    <select name="sort" class="border-gray-300 rounded-lg text-sm" onchange="this.form.submit()">
                        <option value="priority" {{ $sort === 'priority' ? 'selected' : '' }}>{{ __('db.Call date (most urgent first)') }}</option>
                        <option value="newest" {{ $sort === 'newest' ? 'selected' : '' }}>{{ __('db.Newest added') }}</option>
                    </select>
                </div>
                @if (request()->hasAny(['status', 'search', 'assigned_to', 'due', 'registered', 'active_batches', 'sort', 'today', 'metric']))
                <a href="{{ route('matchmaker.clients.index') }}" class="text-sm text-gray-500 px-2 py-2 hover:underline">{{ __('db.Clear') }}</a>
                @endif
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

        {{-- Phones: one card per client (the wide table needs side-scrolling there). --}}
        <div class="sm:hidden space-y-3">
            @forelse ($clients as $lead)
            <div class="bg-white rounded-xl shadow-sm p-4 border-l-4" style="border-color: var(--mm-plum);">
                <div class="flex items-start justify-between gap-2">
                    <a href="{{ route('matchmaker.clients.show', $lead) }}" class="font-semibold text-gray-800 hover:underline">{{ $lead->name }}</a>
                    <span class="text-[11px] px-2 py-0.5 rounded-full font-semibold whitespace-nowrap" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status, true) }}</span>
                </div>
                <div class="mt-1.5 text-sm text-gray-600">
                    @if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else{{ $lead->email ?: '—' }}@endif
                </div>
                <x-lead-stage :lead="$lead" class="mt-2" />
                <x-lead-facts :lead="$lead" class="mt-2" />
                <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-500">
                    <x-follow-up-date :lead="$lead" />
                    <span>⭐ {{ $lead->shortlistItems->count() }}</span>
                    @if ($lead->nikahPackage)<span>💳 {{ $lead->nikahPackage->name }}</span>@endif
                    @if ($canManageTeam)<span>👤 {{ $lead->assignedTo?->name ?? __('db.Unassigned') }}</span>@endif
                </div>
                @unless (in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES, true))
                <x-lead-quick-update :lead="$lead" />
                @endunless
                <a href="{{ route('matchmaker.clients.show', $lead) }}" class="mt-3 block text-center text-sm font-semibold text-white rounded-lg py-2 hover:opacity-90 transition" style="background: var(--mm-plum);">{{ __('db.Open') }} →</a>
            </div>
            @empty
            <div class="bg-white rounded-xl shadow-sm p-6 text-center text-gray-400 text-sm">{{ __('db.No clients yet.') }} <a href="{{ route('matchmaker.clients.create') }}" class="hover:underline" style="color: var(--mm-plum);">{{ __('db.Add your first one') }}</a>.</div>
            @endforelse
            @if ($clients->hasPages())
            <div>{{ $clients->links() }}</div>
            @endif
        </div>

        <div class="hidden sm:block bg-white rounded-xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                            <th class="px-4 py-3">{{ __('db.Client') }}</th>
                            <th class="px-4 py-3">{{ __('db.Status') }}</th>
                            <th class="px-4 py-3">{{ __('db.Progress') }}</th>
                            <th class="px-4 py-3">{{ __('db.Follow-up') }}</th>
                            <th class="px-4 py-3">{{ __('db.Linked Profile') }}</th>
                            <th class="px-4 py-3">{{ __('db.Profiles Shared') }}</th>
                            <th class="px-4 py-3">{{ __('db.Package') }}</th>
                            @if ($canManageTeam)
                            <th class="px-4 py-3">{{ __('db.Nikah Counselor') }}</th>
                            @endif
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($clients as $lead)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('matchmaker.clients.show', $lead) }}" class="font-medium text-gray-800 hover:underline">{{ $lead->name }}</a>
                                <p class="text-xs text-gray-500 mt-0.5">@if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else{{ $lead->email ?: '—' }}@endif</p>
                                <x-lead-stage :lead="$lead" class="mt-1.5" />
                                <x-lead-facts :lead="$lead" class="mt-1.5 max-w-md" />
                                @unless (in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES, true))
                                <x-lead-quick-update :lead="$lead" />
                                @endunless
                            </td>
                            <td class="px-4 py-3">
                                <span class="text-xs px-2 py-0.5 rounded-full font-semibold" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">
                                    {{ \App\Models\Lead::statusLabel($lead->status, true) }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $completed = \App\Support\LeadJourney::completedCount($lead);
                                    $stageCount = count(\App\Support\LeadJourney::STAGES);
                                @endphp
                                <div class="flex items-center gap-2 w-24">
                                    <div class="flex-1 h-1.5 rounded-full bg-gray-100 overflow-hidden">
                                        <div class="h-full rounded-full" style="width: {{ $completed / $stageCount * 100 }}%; background: var(--mm-plum);"></div>
                                    </div>
                                    <span class="text-xs text-gray-400 whitespace-nowrap">{{ $completed }}/{{ $stageCount }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <x-follow-up-date :lead="$lead" />
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-500">
                                {{ $lead->nikahProfile?->user?->name ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-500">
                                {{ $lead->shortlistItems->count() }}
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if ($lead->nikahPackage)
                                <p class="text-gray-700 font-medium">{{ $lead->nikahPackage->name }}</p>
                                <p class="text-gray-400 whitespace-nowrap">
                                    {{ $lead->package_started_at?->format('d M Y') ?? '—' }} – {{ $lead->package_expires_at?->format('d M Y') ?? __('db.No expiry') }}
                                </p>
                                @if ($lead->packageExpired())
                                <span class="text-red-600">{{ __('db.Expired') }}</span>
                                @endif
                                @else
                                <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            @if ($canManageTeam)
                            <td class="px-4 py-3 text-xs text-gray-500">
                                {{ $lead->assignedTo?->name ?? __('db.Unassigned') }}
                            </td>
                            @endif
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('matchmaker.clients.show', $lead) }}" class="text-sm font-semibold hover:underline" style="color: var(--mm-plum);">{{ __('db.Open') }} →</a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="{{ $canManageTeam ? 9 : 8 }}" class="px-4 py-8 text-center text-gray-400 text-sm">{{ __('db.No clients yet.') }} <a href="{{ route('matchmaker.clients.create') }}" class="hover:underline" style="color: var(--mm-plum);">{{ __('db.Add your first one') }}</a>.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($clients->hasPages())
            <div class="px-4 py-3 border-t">{{ $clients->links() }}</div>
            @endif
        </div>

    </div>
</x-matchmaker-layout>
