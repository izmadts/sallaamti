{{-- Owner, 29 Dec 2026: the counselor's dashboard, the same numbers as the NC
     app (App\Support\NcStats). Pick a period like Google Analytics; each
     number says what it means, compares with the period before, and opens
     its list of clients. --}}
@php
    $ncUser = auth()->user();
    $range = \App\Support\NcStats::range(request('range'), request('from'), request('to'));
    $ov = \App\Support\NcStats::overview($ncUser, $range);
    $listUrl = fn ($metric) => route('matchmaker.clients.index', array_filter([
        'metric' => $metric, 'range' => $range['key'],
        'from' => $range['key'] === 'custom' ? $range['from_date'] : null,
        'to' => $range['key'] === 'custom' ? $range['to_date'] : null,
    ]));
    $fmt = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d M');
    $verified = collect($ov['period'])->firstWhere('key', 'verified');
    $goal = $ov['target']['daily'] * $ov['target']['days'];
@endphp
<div class="space-y-4">
    <div class="bg-white rounded-xl shadow-sm p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="font-bold text-gray-800 text-lg">📊 {{ __('db.My work') }}</h3>
                <p class="text-xs text-gray-500">{{ $range['label'] }}: {{ $fmt($range['from_date']) }}@if ($range['from_date'] !== $range['to_date']) – {{ $fmt($range['to_date']) }}@endif
                    · {{ __('db.compared with') }} {{ $fmt($range['prev_from_date']) }}@if ($range['prev_from_date'] !== $range['prev_to_date']) – {{ $fmt($range['prev_to_date']) }}@endif</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach ($ov['ranges'] as $r)
            @continue($r['key'] === 'custom')
            <a href="{{ request()->fullUrlWithQuery(['range' => $r['key'], 'from' => null, 'to' => null]) }}"
               class="text-sm font-semibold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5 {{ $range['key'] === $r['key'] ? 'text-white shadow' : 'bg-pink-50 text-pink-900 hover:bg-pink-100' }}"
               @if ($range['key'] === $r['key']) style="background: var(--mm-plum);" @endif>{{ $r['label'] }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="range" value="custom">
            <div>
                <label class="text-xs font-semibold text-gray-500 block mb-1">{{ __('db.From') }}</label>
                <input type="date" name="from" value="{{ $range['from_date'] }}" max="{{ \App\Support\NcWork::today() }}" class="border-gray-300 rounded-lg text-sm" required>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 block mb-1">{{ __('db.To') }}</label>
                <input type="date" name="to" value="{{ $range['to_date'] }}" max="{{ \App\Support\NcWork::today() }}" class="border-gray-300 rounded-lg text-sm" required>
            </div>
            <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90 hover:-translate-y-0.5 transition {{ $range['key'] === 'custom' ? 'ring-2 ring-pink-300' : '' }}" style="background: var(--mm-plum-dark);">📅 {{ __('db.Custom dates') }}</button>
        </form>
    </div>

    {{-- Target --}}
    <div class="rounded-xl shadow-sm p-4 text-white bg-emerald-600">
        <div class="flex items-center justify-between gap-2">
            <p class="font-bold">🎯 {{ __('db.Verified against your target') }}</p>
            <p class="text-2xl font-extrabold">{{ $verified['count'] }} / {{ $goal }}</p>
        </div>
        <div class="mt-2 h-3 rounded-full bg-white/30 overflow-hidden">
            <div class="h-3 rounded-full bg-white" style="width: {{ $goal > 0 ? min(100, round($verified['count'] * 100 / $goal)) : 0 }}%"></div>
        </div>
        <p class="text-xs mt-1 opacity-90">{{ __('db.Target: :n verified a day.', ['n' => $ov['target']['daily']]) }}</p>
    </div>

    <div>
        <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">{{ __('db.What happened in this period') }}</p>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
            @foreach ($ov['period'] as $m)
            @php
                $up = $m['change_percent'] !== null && $m['change_percent'] > 0;
                $down = $m['change_percent'] !== null && $m['change_percent'] < 0;
            @endphp
            <a @if ($m['opens_list']) href="{{ $listUrl($m['key']) }}" @endif
               class="block rounded-xl shadow-sm p-3 text-white transition {{ $m['opens_list'] ? 'hover:-translate-y-0.5 hover:shadow-md cursor-pointer' : '' }}" style="background: {{ $m['color'] }};" title="{{ $m['help'] }}">
                <p class="text-xs font-semibold opacity-90">{{ $m['icon'] }} {{ $m['label'] }}</p>
                <p class="text-3xl font-extrabold leading-tight">{{ $m['count'] }}</p>
                <p class="text-[11px] font-semibold">
                    @if ($up)▲ {{ $m['change_percent'] }}%@elseif ($down)▼ {{ abs($m['change_percent']) }}%@else — @endif
                    <span class="opacity-80">({{ __('db.before') }}: {{ $m['previous'] }})</span>
                </p>
                <p class="text-[11px] leading-snug mt-1 opacity-90">{{ $m['help'] }}</p>
            </a>
            @endforeach
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm p-4">
        <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">{{ __('db.Your leads right now') }}</p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('matchmaker.clients.index') }}" class="text-sm font-bold px-3 py-2 rounded-lg text-white hover:-translate-y-0.5 transition" style="background: var(--mm-plum);">🗂️ {{ __('db.All') }}: {{ $ov['now']['total'] }}</a>
            <a href="{{ route('matchmaker.clients.index', ['due' => 1]) }}" class="text-sm font-bold px-3 py-2 rounded-lg bg-rose-600 text-white hover:-translate-y-0.5 transition">📞 {{ __('db.Calls Due Today') }}: {{ $ov['now']['calls_due_today'] }}@if ($ov['now']['overdue']) <span class="opacity-90">({{ __('db.late') }}: {{ $ov['now']['overdue'] }})</span>@endif</a>
            @foreach ($ov['now']['statuses'] as $s)
            <a href="{{ route('matchmaker.clients.index', ['status' => $s['key']]) }}" class="text-sm font-bold px-3 py-2 rounded-lg hover:-translate-y-0.5 transition" style="background: {{ $s['bg'] }}; color: {{ $s['fg'] }};">{{ $s['label'] }}: {{ $s['count'] }}</a>
            @endforeach
        </div>
    </div>
</div>
