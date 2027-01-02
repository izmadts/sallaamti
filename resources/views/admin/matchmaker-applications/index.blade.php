<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">🤝 Nikah Counselors</h2>
    </x-slot>

    @php
        // Owner, 2 Jan 2027: performance like Google Search Console (period
        // chips, every number against the period before), a leaderboard with
        // each counselor's payout account, then the application pipeline.
        $keep = fn (array $extra = []) => array_filter(array_merge(request()->only(['range', 'from', 'to', 'status', 'card_status', 'q']), $extra), fn ($v) => $v !== null && $v !== '');
        $fmtDate = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d M');
        $period = $range['from_date'] === $range['to_date'] ? $fmtDate($range['from_date']) : $fmtDate($range['from_date']) . ' – ' . $fmtDate($range['to_date']);
        $prevPeriod = $range['prev_from_date'] === $range['prev_to_date'] ? $fmtDate($range['prev_from_date']) : $fmtDate($range['prev_from_date']) . ' – ' . $fmtDate($range['prev_to_date']);
        $canSeePayout = auth()->user()?->can('commissions.view');
        $methodLabel = fn ($m) => ['jazzcash' => '📱 JazzCash', 'easypaisa' => '💚 EasyPaisa', 'bank_transfer' => '🏦 Bank'][$m] ?? ($m ? ucfirst($m) : null);
        $stageColor = fn ($s) => match (true) {
            $s === 'certified' => ['#dcfce7', '#166534'],
            in_array($s, \App\Models\MatchmakerApplication::TERMINAL_EXIT_STATUSES, true) => ['#fee2e2', '#991b1b'],
            default => ['#fef3c7', '#92400e'],
        };
        $medal = fn ($i) => [0 => '🥇', 1 => '🥈', 2 => '🥉'][$i] ?? '#' . ($i + 1);
    @endphp

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 space-y-6">

            {{-- ───────── Period (like Search Console) ───────── --}}
            <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-lg font-extrabold text-gray-800">📊 Team performance</p>
                        <p class="text-sm text-gray-500">{{ $range['label'] }} · <strong>{{ $period }}</strong> <span class="text-gray-400">· compared with {{ $prevPeriod }}</span></p>
                    </div>
                </div>
                <div class="flex gap-2 overflow-x-auto mt-3 pb-1">
                    @foreach ($ranges as $r)
                        @continue($r['key'] === 'custom')
                        <a href="{{ request()->url() . '?' . http_build_query($keep(['range' => $r['key'], 'from' => null, 'to' => null, 'page' => null])) }}"
                           class="whitespace-nowrap text-sm font-bold px-4 py-2 rounded-full transition hover:-translate-y-0.5 hover:shadow"
                           style="{{ $range['key'] === $r['key'] ? 'background:#0d6b6b;color:#fff' : 'background:#f1f5f9;color:#334155' }}">{{ $r['label'] }}</a>
                    @endforeach
                </div>
                <form method="GET" class="flex flex-wrap items-end gap-2 mt-3">
                    @foreach ($keep(['range' => null, 'from' => null, 'to' => null, 'page' => null]) as $k => $v)
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endforeach
                    <input type="hidden" name="range" value="custom">
                    <label class="text-xs text-gray-500">From<br><input type="date" name="from" value="{{ $range['from_date'] }}" max="{{ now()->toDateString() }}" class="border-gray-300 rounded-lg text-sm"></label>
                    <label class="text-xs text-gray-500">To<br><input type="date" name="to" value="{{ $range['to_date'] }}" max="{{ now()->toDateString() }}" class="border-gray-300 rounded-lg text-sm"></label>
                    <button class="text-sm font-bold px-4 py-2 rounded-lg text-white transition hover:-translate-y-0.5 hover:shadow" style="background: {{ $range['key'] === 'custom' ? '#0d6b6b' : '#475569' }}">📅 Custom dates</button>
                </form>
            </div>

            {{-- ───────── Cards ───────── --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                @foreach ($cards as $c)
                    @php
                        $up = ($c['change_percent'] ?? 0) > 0;
                        $down = ($c['change_percent'] ?? 0) < 0;
                        // Fewer closed leads is the good direction.
                        $good = $c['key'] === 'closed' ? $down : $up;
                        $bad = $c['key'] === 'closed' ? $up : $down;
                    @endphp
                    <div class="rounded-2xl p-4 text-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg" style="background: linear-gradient(135deg, {{ $c['color'] }} 0%, {{ $c['color'] }}cc 100%)">
                        <p class="text-sm font-semibold opacity-90">{{ $c['icon'] }} {{ $c['label'] }}</p>
                        <p class="text-3xl font-extrabold mt-1">{{ is_float($c['count']) ? number_format($c['count'], 1) : number_format($c['count']) }}</p>
                        <p class="text-xs mt-1">
                            @if ($c['change_percent'] !== null)
                                <span class="font-bold px-1.5 py-0.5 rounded" style="background: {{ $good ? 'rgba(255,255,255,.95)' : ($bad ? 'rgba(0,0,0,.25)' : 'rgba(255,255,255,.25)') }}; color: {{ $good ? '#047857' : '#fff' }}">
                                    {{ $up ? '▲' : ($down ? '▼' : '•') }} {{ abs($c['change_percent']) }}%
                                </span>
                            @endif
                            <span class="opacity-80">before: {{ is_float($c['previous']) ? number_format($c['previous'], 1) : number_format($c['previous']) }}</span>
                        </p>
                    </div>
                @endforeach
            </div>

            {{-- ───────── Leaderboard ───────── --}}
            <div class="bg-white rounded-2xl shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b flex flex-wrap items-center justify-between gap-2" style="background: linear-gradient(90deg, #ecfdf5, #fff)">
                    <div>
                        <p class="font-extrabold text-gray-800">🏆 Counselors · {{ $range['label'] }}</p>
                        <p class="text-xs text-gray-500">{{ $leaderboard->count() }} working counselors · best first (verified, registered, contacted)</p>
                    </div>
                    @unless ($canSeePayout)
                        <span class="text-xs text-gray-400">Payout accounts: commissions permission only</span>
                    @endunless
                </div>

                @if ($leaderboard->isEmpty())
                    <p class="p-6 text-gray-500">No working counselors yet.</p>
                @else
                {{-- Phones: one card per counselor --}}
                <div class="divide-y md:hidden">
                    @foreach ($leaderboard as $i => $row)
                        @php
                            $s = $row['stats'];
                            $app = $row['application'];
                            $u = $row['user'];
                            $conv = $s['given'] > 0 ? round($s['verified'] * 100 / $s['given']) : null;
                            $link = $app ? route('admin.matchmaker-applications.show', $app) : route('admin.users.show', $u);
                        @endphp
                        <div class="p-4">
                            <div class="flex items-center gap-3">
                                <span class="text-xl w-8 text-center">{{ $medal($i) }}</span>
                                <a href="{{ $link }}" class="flex-1 min-w-0">
                                    <p class="font-bold text-gray-800 truncate">{{ $u->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $app?->counselor_code ?? 'Role by admin' }} @if ($app && $app->level) · {{ \App\Models\MatchmakerApplication::LEVELS[$app->level] ?? $app->level }} @endif</p>
                                </a>
                                <span class="text-sm font-extrabold px-2 py-1 rounded-lg" style="background:#dcfce7;color:#166534">✅ {{ $s['verified'] }}</span>
                            </div>
                            <div class="grid grid-cols-4 gap-1 mt-3 text-center text-xs">
                                @foreach (['given' => '📥', 'contacted' => '📞', 'registered' => '📝', 'called' => '☎️', 'whatsapped' => '💬', 'online_hours' => '⏱️', 'closed' => '🔒'] as $k => $ic)
                                    <div class="rounded-lg py-1.5" style="background:#f8fafc"><span class="block font-extrabold text-gray-800 text-sm">{{ $s[$k] }}</span>{{ $ic }}</div>
                                @endforeach
                                <div class="rounded-lg py-1.5" style="background:#f0fdfa"><span class="block font-extrabold text-sm" style="color:#0f766e">{{ $conv !== null ? $conv . '%' : '–' }}</span>🎯</div>
                            </div>
                            @if ($canSeePayout)
                                @include('admin.matchmaker-applications.partials.payout', ['app' => $app, 'methodLabel' => $methodLabel])
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- Desktop: a table --}}
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-xs uppercase tracking-wide text-gray-500" style="background:#f8fafc">
                                <th class="px-3 py-3 text-left">#</th>
                                <th class="px-3 py-3 text-left">Counselor</th>
                                @foreach (\App\Support\NcTeamStats::METRICS as $k => [$label, $icon])
                                    <th class="px-2 py-3 text-center whitespace-nowrap" title="{{ $label }}">{{ $icon }}<br>{{ $label }}</th>
                                @endforeach
                                <th class="px-2 py-3 text-center" title="Verified ÷ leads given">🎯<br>Conversion</th>
                                @if ($canSeePayout)<th class="px-3 py-3 text-left">💳 Payout account</th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($leaderboard as $i => $row)
                                @php
                                    $s = $row['stats'];
                                    $app = $row['application'];
                                    $u = $row['user'];
                                    $conv = $s['given'] > 0 ? round($s['verified'] * 100 / $s['given']) : null;
                                    $link = $app ? route('admin.matchmaker-applications.show', $app) : route('admin.users.show', $u);
                                @endphp
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-3 py-3 text-lg">{{ $medal($i) }}</td>
                                    <td class="px-3 py-3">
                                        <a href="{{ $link }}" class="font-bold text-gray-800 hover:underline">{{ $u->name }}</a>
                                        <p class="text-xs text-gray-500">{{ $app?->counselor_code ?? 'Role by admin' }} @if ($app && $app->level) · {{ \App\Models\MatchmakerApplication::LEVELS[$app->level] ?? $app->level }} @endif</p>
                                        <div class="text-xs" onclick="event.stopPropagation()"><x-phone-actions :phone="$app?->mobile_number ?? $u->phone" /></div>
                                    </td>
                                    @foreach (array_keys(\App\Support\NcTeamStats::METRICS) as $k)
                                        <td class="px-2 py-3 text-center font-bold {{ $s[$k] ? 'text-gray-800' : 'text-gray-300' }}" @if ($k === 'verified' && $s[$k]) style="color:#059669" @endif>{{ $s[$k] }}</td>
                                    @endforeach
                                    <td class="px-2 py-3 text-center font-extrabold" style="color:#0f766e">{{ $conv !== null ? $conv . '%' : '–' }}</td>
                                    @if ($canSeePayout)
                                        <td class="px-3 py-3" style="min-width: 220px">@include('admin.matchmaker-applications.partials.payout', ['app' => $app, 'methodLabel' => $methodLabel, 'compact' => true])</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>

            {{-- ───────── Pipeline: stage chips + search ───────── --}}
            <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="font-extrabold text-gray-800">🧭 Applications pipeline</p>
                    <form method="GET" class="flex gap-2 w-full sm:w-auto">
                        @foreach ($keep(['q' => null, 'page' => null]) as $k => $v)
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endforeach
                        <input type="search" name="q" value="{{ $search }}" placeholder="Name, phone, code or area" class="border-gray-300 rounded-lg text-sm flex-1" style="min-width: 220px">
                        <button class="text-sm font-bold px-4 py-2 rounded-lg text-white transition hover:-translate-y-0.5 hover:shadow" style="background:#0d6b6b">🔍 Search</button>
                    </form>
                </div>
                <div class="flex gap-2 overflow-x-auto pb-1">
                    @php
                        $total = $stageCounts->sum();
                    @endphp
                    <a href="{{ request()->url() . '?' . http_build_query($keep(['status' => null, 'card_status' => null, 'page' => null])) }}"
                       class="whitespace-nowrap text-sm font-bold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5"
                       style="{{ !request('status') && !request('card_status') ? 'background:#0d6b6b;color:#fff' : 'background:#f1f5f9;color:#334155' }}">All · {{ $total }}</a>
                    @foreach (\App\Models\MatchmakerApplication::STEPS + ['rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'] as $value => $label)
                        @php
                            [$bg, $fg] = $stageColor($value);
                        @endphp
                        <a href="{{ request()->url() . '?' . http_build_query($keep(['status' => $value, 'card_status' => null, 'page' => null])) }}"
                           class="whitespace-nowrap text-sm font-bold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5"
                           style="{{ request('status') === $value ? 'background:#0d6b6b;color:#fff' : "background:$bg;color:$fg" }}">{{ $label }} · {{ $stageCounts[$value] ?? 0 }}</a>
                    @endforeach
                    @if ($pendingCardRequests > 0)
                        <a href="{{ request()->url() . '?' . http_build_query($keep(['card_status' => 'requested', 'status' => null, 'page' => null])) }}"
                           class="whitespace-nowrap text-sm font-bold px-3 py-1.5 rounded-full" style="{{ request('card_status') === 'requested' ? 'background:#0d6b6b;color:#fff' : 'background:#ede9fe;color:#5b21b6' }}">🪪 Card requests · {{ $pendingCardRequests }}</a>
                    @endif
                </div>
            </div>

            @if ($directRoleUsers->isNotEmpty())
            <div class="bg-white rounded-2xl shadow-sm overflow-hidden">
                <div class="px-5 py-3 bg-amber-50 border-b border-amber-100">
                    <p class="font-semibold text-amber-800 text-sm">⚠️ Assigned Directly by Admin — no application record</p>
                    <p class="text-xs text-amber-700 mt-1">These accounts have the Nikah Counselor role but never went through the 10-stage pipeline below — admin granted it directly from Users → Roles. They still earn commission at the base tier (no counselor code, no certificate, no public level until a formal record exists).</p>
                </div>
                <div class="divide-y">
                    @foreach ($directRoleUsers as $user)
                    <div class="p-4 flex justify-between items-center flex-wrap gap-3 hover:bg-gray-50 transition cursor-pointer" onclick="window.location='{{ route('admin.users.show', $user) }}'">
                        <div>
                            <p class="font-medium text-gray-800">{{ $user->name }}</p>
                            @if ($user->email)
                            <p class="text-sm text-gray-500">{{ $user->email }}</p>
                            @else
                            <p class="text-sm text-gray-500" onclick="event.stopPropagation()"><x-phone-actions :phone="$user->phone" /></p>
                            @endif
                            @if ($stats = $activityStats[$user->id] ?? null)
                            <p class="text-xs text-gray-400 mt-1">All time: {{ $stats['leads'] }} leads · {{ $stats['touched'] }} touched · {{ $stats['status_changes'] }} status changes</p>
                            @endif
                        </div>
                        <span class="text-xs px-2 py-1 rounded-full font-semibold bg-amber-100 text-amber-800">Role Assigned by Admin</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- ───────── Applications ───────── --}}
            <div class="bg-white rounded-2xl shadow-sm divide-y">
                @forelse ($applications as $application)
                @php
                    [$bg, $fg] = $stageColor($application->status);
                @endphp
                {{-- A clickable <div> (not an <a>) so the phone's own WhatsApp/copy
                     link can live in the row without nesting links. --}}
                <div class="p-4 sm:p-5 flex justify-between items-start flex-wrap gap-3 hover:bg-gray-50 transition cursor-pointer" onclick="window.location='{{ route('admin.matchmaker-applications.show', $application) }}'">
                    <div class="flex items-start gap-3 min-w-0">
                        <span class="w-10 h-10 rounded-full flex items-center justify-center font-extrabold text-white shrink-0" style="background:#0d6b6b">{{ mb_strtoupper(mb_substr($application->full_name, 0, 1)) }}</span>
                        <div class="min-w-0">
                            <p class="font-bold text-gray-800">{{ $application->full_name }}
                                @if ($application->counselor_code)
                                <span class="text-xs font-normal text-gray-400">· {{ $application->counselor_code }}</span>
                                @endif
                            </p>
                            <p class="text-sm text-gray-500" onclick="event.stopPropagation()">
                                <x-phone-actions :phone="$application->mobile_number" /> @if ($application->area) · {{ $application->area }} @endif
                            </p>
                            <p class="text-xs text-gray-400 mt-1">Applied {{ $application->created_at->format('d M Y, h:i A') }} · {{ $application->created_at->diffForHumans() }}</p>
                            @if ($application->user_id && ($stats = $activityStats[$application->user_id] ?? null))
                            <p class="text-xs text-gray-500 mt-1">All time: <strong>{{ $stats['leads'] }}</strong> leads · <strong>{{ $stats['touched'] }}</strong> touched · <strong>{{ $stats['status_changes'] }}</strong> status changes</p>
                            @endif
                            @if ($canSeePayout && $application->payout_account_number)
                            <div class="mt-1" onclick="event.stopPropagation()">@include('admin.matchmaker-applications.partials.payout', ['app' => $application, 'methodLabel' => $methodLabel, 'compact' => true])</div>
                            @endif
                        </div>
                    </div>

                    <span class="flex flex-col items-end gap-1">
                        <span class="text-xs px-2.5 py-1 rounded-full font-bold" style="background: {{ $bg }}; color: {{ $fg }}">
                            {{ \App\Models\MatchmakerApplication::STEPS[$application->status] ?? ucfirst($application->status) }}
                        </span>
                        {{-- 'status' stays 'certified' even after Deactivate Counselor;
                             this is what says whether the account can still log in. --}}
                        @if ($application->status === 'certified' && $application->user && !$application->user->is_active)
                        <span class="text-xs px-2 py-1 rounded-full font-semibold bg-red-100 text-red-800">Deactivated</span>
                        @endif
                    </span>
                </div>
                @empty
                <p class="p-6 text-gray-500">{{ $search !== '' ? 'No application matches "' . $search . '".' : 'No applications yet.' }}</p>
                @endforelse
            </div>

            {{ $applications->links() }}
        </div>
    </div>
</x-admin-layout>
