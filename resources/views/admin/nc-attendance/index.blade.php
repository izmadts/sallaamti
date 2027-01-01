<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.leads.index') }}" class="text-gray-400 hover:text-gray-600">Leads</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">🕒 NC Attendance</span>
        </div>
    </x-slot>

    @php
        $presenceStyle = ['online' => 'bg-emerald-500 text-white', 'break' => 'bg-amber-500 text-white', 'offline' => 'bg-gray-400 text-white'];
        $presenceLabel = ['online' => '🟢 Online', 'break' => '☕ Break', 'offline' => '⚫ Offline'];
        $attStyle = ['full' => 'bg-emerald-600 text-white', 'half' => 'bg-amber-500 text-white', 'absent' => 'bg-rose-600 text-white', 'leave' => 'bg-sky-600 text-white'];
        $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $defaultDays = array_map('intval', explode(',', (string) $settings['nc_default_work_days']));
        $mins = fn ($m) => $m >= 60 ? intdiv((int) $m, 60) . 'h ' . ((int) $m % 60) . 'm' : ((int) $m) . 'm';
        $time = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->setTimezone(\App\Support\NcWork::TZ)->format('h:i A') : '—';
    @endphp

    <div class="py-6">
        <div class="max-w-6xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">

            @if (session('status'))
            <div class="rounded-lg px-4 py-3 bg-green-50 text-green-800 text-sm font-semibold">✅ {{ session('status') }}</div>
            @endif
            @if ($errors->any())
            <div class="rounded-lg px-4 py-3 bg-red-50 text-red-700 text-sm">
                @foreach ($errors->all() as $error)<p>⚠️ {{ $error }}</p>@endforeach
            </div>
            @endif

            <div class="bg-white rounded-xl shadow-sm p-4 flex flex-wrap items-end gap-3">
                <form method="GET" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div>
                        <label class="text-xs font-semibold text-gray-500 block mb-1">Day (Pakistan time)</label>
                        <input type="date" name="date" value="{{ $date }}" max="{{ \App\Support\NcWork::today() }}" class="border-gray-300 rounded-lg text-sm" onchange="this.form.submit()">
                    </div>
                </form>
                <div class="flex flex-wrap gap-2">
                    @foreach (['all' => 'All', 'office' => '🏢 Office (CR)', 'online' => '🏠 Online NC'] as $key => $label)
                    <a href="{{ route('admin.nc-attendance.index', ['date' => $date, 'tab' => $key]) }}"
                       class="text-sm font-semibold px-3 py-1.5 rounded-full transition hover:-translate-y-0.5 {{ $tab === $key ? 'bg-teal-600 text-white shadow' : 'bg-teal-50 text-teal-800 hover:bg-teal-100' }}">{{ $label }}</a>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500 w-full">{{ $isToday ? 'Today: figures are live. The day is written at 23:30 (nc:daily-summary).' : 'Saved summary for this day.' }}
                    Full = Online + {{ $settings['nc_full_minutes'] }} min active + {{ $settings['nc_full_min_leads'] }} leads touched · Half = {{ $settings['nc_half_minutes'] }}+ min · Absent = less, or never Online.</p>
            </div>

            @forelse ($rows as $row)
            @php
                $u = $row['user']; $f = $row['figures']; $p = $row['profile'];
                $att = $row['attendance'];
            @endphp
            <div x-data="{ edit: false, change: false }" class="bg-white rounded-xl shadow-sm p-4 border-l-4 {{ $row['type'] === 'office' ? 'border-indigo-500' : 'border-teal-500' }}">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-bold text-gray-800">{{ $u->name }}</p>
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full {{ $row['type'] === 'office' ? 'bg-indigo-100 text-indigo-800' : 'bg-teal-100 text-teal-800' }}">{{ $row['type'] === 'office' ? '🏢 Office' : '🏠 Online' }}</span>
                    @if ($isToday)
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full {{ $presenceStyle[$row['presence']] ?? '' }}">{{ $presenceLabel[$row['presence']] ?? $row['presence'] }}@if ($row['presence'] === 'break' && $p?->break_reason) · {{ $p->break_reason }}@endif</span>
                    @endif
                    @if (! $row['work_day'])<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">Day off</span>@endif
                    @if ($att)
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full {{ $attStyle[$att] ?? 'bg-gray-200' }}">{{ ucfirst($att) }}{{ $row['summary']?->attendance_override ? ' (changed)' : '' }}</span>
                    @endif
                    @if (! empty($f['late']))<span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-orange-100 text-orange-800">⏰ Late</span>@endif
                    <div class="ms-auto flex flex-wrap gap-2">
                        <button type="button" @click="change = !change" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-amber-500 text-white hover:-translate-y-0.5 transition">✏️ Change attendance</button>
                        <button type="button" @click="edit = !edit" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-teal-600 text-white hover:-translate-y-0.5 transition">⚙️ Work details</button>
                        @if ($row['type'] === 'office' && $isToday)
                        <form method="POST" action="{{ route('admin.nc-attendance.allow-outside', $u) }}">@csrf
                            <button class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-indigo-600 text-white hover:-translate-y-0.5 transition" title="Let them go Online from outside the office until midnight">📍 Allow outside today</button>
                        </form>
                        @endif
                    </div>
                </div>

                <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-2 text-center">
                    <div class="rounded-lg bg-emerald-50 p-2"><p class="font-bold text-emerald-700">{{ $mins($f['active_minutes'] ?? 0) }}</p><p class="text-[11px] text-gray-500">Active</p></div>
                    <div class="rounded-lg bg-sky-50 p-2"><p class="font-bold text-sky-700">{{ $mins($f['on_call_minutes'] ?? 0) }}</p><p class="text-[11px] text-gray-500">On call</p></div>
                    <div class="rounded-lg bg-amber-50 p-2"><p class="font-bold text-amber-700">{{ $mins($f['break_minutes'] ?? 0) }} · {{ $f['break_count'] ?? 0 }}×</p><p class="text-[11px] text-gray-500">Break</p></div>
                    <div class="rounded-lg bg-gray-50 p-2"><p class="font-bold text-gray-700">{{ $time($f['first_online_at'] ?? null) }}</p><p class="text-[11px] text-gray-500">First Online</p></div>
                    <div class="rounded-lg bg-indigo-50 p-2"><p class="font-bold text-indigo-700">{{ $f['leads_assigned'] ?? 0 }}</p><p class="text-[11px] text-gray-500">Leads given</p></div>
                    <div class="rounded-lg bg-violet-50 p-2"><p class="font-bold text-violet-700">{{ $f['leads_touched'] ?? 0 }}</p><p class="text-[11px] text-gray-500">Leads touched</p></div>
                    <div class="rounded-lg bg-blue-50 p-2"><p class="font-bold text-blue-700">{{ $f['calls'] ?? 0 }}</p><p class="text-[11px] text-gray-500">📞 Calls</p></div>
                    <div class="rounded-lg bg-green-50 p-2"><p class="font-bold text-green-700">{{ $f['whatsapps'] ?? 0 }}</p><p class="text-[11px] text-gray-500">💬 WhatsApp</p></div>
                    <div class="rounded-lg bg-emerald-100 p-2"><p class="font-bold text-emerald-800">{{ $f['verified_count'] ?? 0 }}/{{ $f['target'] ?? '' }}</p><p class="text-[11px] text-gray-500">✅ Verified</p></div>
                    <div class="rounded-lg bg-teal-50 p-2"><p class="font-bold text-teal-700">{{ $f['follow_ups_set'] ?? 0 }}</p><p class="text-[11px] text-gray-500">Follow-ups set</p></div>
                    <div class="rounded-lg bg-rose-50 p-2"><p class="font-bold text-rose-700">{{ $f['follow_ups_overdue_end'] ?? 0 }}</p><p class="text-[11px] text-gray-500">Calls overdue</p></div>
                    <div class="rounded-lg bg-gray-50 p-2"><p class="font-bold text-gray-700">{{ $time($f['last_offline_at'] ?? null) }}</p><p class="text-[11px] text-gray-500">Last Offline</p></div>
                </div>
                @if (! empty($f['status_counts']))
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($f['status_counts'] as $status => $n)
                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($status) }}">{{ \App\Models\Lead::statusLabel($status) }}: {{ $n }}</span>
                    @endforeach
                </div>
                @endif
                @if ($row['report'])
                <div class="mt-3 rounded-lg p-3 text-sm" style="background:#ecfdf5; border:1px solid #a7f3d0">
                    <p class="font-semibold text-emerald-800">📝 Daily report · {{ $row['report']->submitted_at?->timezone('Asia/Karachi')->format('h:i A') }}</p>
                    <p class="text-gray-800 mt-1">“{{ $row['report']->note }}”</p>
                    @if ($row['report']->figures)
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($row['report']->figures as $fig)
                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full text-white" style="background: {{ $fig['color'] ?? '#6b7280' }}">{{ $fig['icon'] ?? '' }} {{ $fig['label'] ?? '' }}: {{ $fig['count'] ?? 0 }}</span>
                        @endforeach
                    </div>
                    @endif
                </div>
                @elseif ($row['work_day'] && ($row['summary'] || $isToday))
                <p class="mt-2 text-xs text-amber-700 font-semibold">📝 No daily report yet</p>
                @endif
                @if ($row['summary']?->attendance_override)
                <p class="mt-2 text-xs text-gray-500">✏️ Changed from {{ ucfirst($row['summary']->attendance ?? '—') }} by {{ $row['summary']->overrideBy?->name ?? 'admin' }}: “{{ $row['summary']->override_reason }}”</p>
                @endif

                <form x-show="change" x-cloak method="POST" action="{{ route('admin.nc-attendance.override', $u) }}" class="mt-3 bg-amber-50 rounded-lg p-3 flex flex-wrap items-end gap-3">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date }}">
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Attendance</label>
                        <select name="attendance" class="border-gray-300 rounded-lg text-sm" required>
                            @foreach (\App\Models\NcDailySummary::ATTENDANCE as $a)
                            <option value="{{ $a }}" @selected($att === $a)>{{ ucfirst($a) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex-1 min-w-[200px]">
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Reason (required)</label>
                        <input type="text" name="reason" required minlength="3" maxlength="500" class="border-gray-300 rounded-lg text-sm w-full" placeholder="e.g. Approved leave, internet was down…">
                    </div>
                    <button class="text-sm font-bold px-4 py-2 rounded-lg bg-amber-600 text-white hover:-translate-y-0.5 transition">Save</button>
                </form>

                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.nc-attendance.profile', $u) }}" class="mt-3 bg-teal-50 rounded-lg p-3 grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
                    @csrf
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Kind of NC</label>
                        <select name="nc_type" class="border-gray-300 rounded-lg text-sm w-full">
                            <option value="">Automatic ({{ $row['type'] === 'office' ? 'Office' : 'Online' }})</option>
                            <option value="office" @selected($p?->nc_type === 'office')>🏢 Office (CR)</option>
                            <option value="online" @selected($p?->nc_type === 'online')>🏠 Online NC</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Shift start</label>
                        <input type="time" name="shift_start" value="{{ $p?->shift_start }}" placeholder="{{ $settings['nc_default_shift_start'] }}" class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Shift end</label>
                        <input type="time" name="shift_end" value="{{ $p?->shift_end }}" class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Daily verification target</label>
                        <input type="number" name="daily_target" min="1" max="200" value="{{ $p?->daily_target }}" placeholder="{{ $settings['nc_daily_target'] }}" class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Status</label>
                        <select name="nc_status" class="border-gray-300 rounded-lg text-sm w-full">
                            <option value="">—</option>
                            <option value="probation" @selected($p?->nc_status === 'probation')>Probation</option>
                            <option value="permanent" @selected($p?->nc_status === 'permanent')>Permanent</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Probation started</label>
                        <input type="date" name="probation_started_at" value="{{ $p?->probation_started_at?->toDateString() }}" class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div class="col-span-2">
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Work days (empty = default)</label>
                        @php $mine = $p?->work_days ? array_map('intval', explode(',', $p->work_days)) : []; @endphp
                        <div class="flex flex-wrap gap-2">
                            @foreach ($days as $n => $d)
                            <label class="text-xs flex items-center gap-1 bg-white rounded px-2 py-1"><input type="checkbox" name="work_days[]" value="{{ $n }}" @checked(in_array($n, $mine, true))> {{ $d }}</label>
                            @endforeach
                        </div>
                    </div>
                    <p class="col-span-2 sm:col-span-3 text-[11px] text-gray-500">Empty fields use the rules below. Automatic kind: Office for a CSR, otherwise Online.</p>
                    <button class="text-sm font-bold px-4 py-2 rounded-lg bg-teal-600 text-white hover:-translate-y-0.5 transition">Save</button>
                </form>
            </div>
            @empty
            <div class="bg-white rounded-xl shadow-sm p-6 text-center text-gray-400 text-sm">No Nikah Counselors here.</div>
            @endforelse

            <div x-data="{ open: {{ $errors->hasAny(array_keys($settings->all())) ? 'true' : 'false' }} }" class="bg-white rounded-xl shadow-sm p-4">
                <button type="button" @click="open = !open" class="font-bold text-gray-800 flex items-center gap-2">📏 Rules <span class="text-xs font-normal text-gray-500">(Settings, for every NC)</span></button>
                <form x-show="open" x-cloak method="POST" action="{{ route('admin.nc-attendance.rules') }}" class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
                    @csrf
                    @php
                        $numbers = [
                            'nc_daily_target' => 'Daily verification target',
                            'nc_full_minutes' => 'Full day: active minutes',
                            'nc_half_minutes' => 'Half day: active minutes',
                            'nc_full_min_leads' => 'Full day: leads touched',
                            'nc_late_grace_minutes' => 'Late after shift start (min)',
                            'nc_auto_offline_minutes' => 'Auto Offline after idle (min)',
                            'nc_auto_offline_grace_minutes' => 'Offline this long after the reminder (min)',
                            'nc_on_call_max_minutes' => 'One call counts at most (min)',
                            'nc_activity_retention_days' => 'Keep raw activity (days)',
                            'nc_office_radius_m' => 'Office radius (metres)',
                        ];
                    @endphp
                    @foreach ($numbers as $key => $label)
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">{{ $label }}</label>
                        <input type="number" name="{{ $key }}" value="{{ old($key, $settings[$key]) }}" required class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    @endforeach
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Default shift start</label>
                        <input type="time" name="nc_default_shift_start" value="{{ old('nc_default_shift_start', $settings['nc_default_shift_start']) }}" required class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Default shift end</label>
                        <input type="time" name="nc_default_shift_end" value="{{ old('nc_default_shift_end', $settings['nc_default_shift_end']) }}" required class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Office latitude</label>
                        <input type="text" name="nc_office_lat" value="{{ old('nc_office_lat', $settings['nc_office_lat']) }}" placeholder="e.g. 31.5204" class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Office longitude</label>
                        <input type="text" name="nc_office_lng" value="{{ old('nc_office_lng', $settings['nc_office_lng']) }}" placeholder="e.g. 74.3587" class="border-gray-300 rounded-lg text-sm w-full">
                    </div>
                    <div class="col-span-2 sm:col-span-4">
                        <label class="text-xs font-semibold text-gray-600 block mb-1">Default work days</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($days as $n => $d)
                            <label class="text-xs flex items-center gap-1 bg-gray-50 rounded px-2 py-1"><input type="checkbox" name="nc_default_work_days[]" value="{{ $n }}" @checked(in_array($n, $defaultDays, true))> {{ $d }}</label>
                            @endforeach
                        </div>
                    </div>
                    <p class="col-span-2 sm:col-span-3 text-[11px] text-gray-500">Office location empty = no location check. When set, an office NC can press Online only within the radius (checked once, when they press it).</p>
                    <button class="text-sm font-bold px-4 py-2 rounded-lg bg-teal-600 text-white hover:-translate-y-0.5 transition">Save rules</button>
                </form>
            </div>
        </div>
    </div>
</x-admin-layout>
