<x-admin-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Leads</h2>
            <div class="flex items-center gap-2">
                @if (auth()->user()->hasRole('admin'))
                <a href="{{ route('admin.leads.duplicates.index') }}" class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90" style="background:#d97706">🔁 Duplicates</a>
                @endif
                <a href="{{ route('admin.leads.by-counselor') }}" class="text-sm font-semibold px-4 py-2 rounded-lg text-gray-600 border border-gray-300 hover:bg-gray-50">📊 By Counselor</a>
                <a href="{{ route('admin.leads.create') }}" class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90" style="background: #0d6b6b">+ Add Lead</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- How to work a lead (owner, 22 Dec 2026): the statuses and the
                 "Calls Due Today" count were confusing staff. Closed by default
                 so it doesn't push the list down every visit. --}}
            <details class="rounded-xl border border-teal-200 bg-teal-50 shadow-sm group">
                <summary class="cursor-pointer select-none px-4 py-3 font-semibold text-teal-900 flex items-center justify-between">
                    <span>🧭 How to work a lead: the steps</span>
                    <span class="text-xs text-teal-700 group-open:hidden">Tap to open</span>
                </summary>
                <div class="px-4 pb-4 text-sm text-gray-700 space-y-3">
                    <ol class="space-y-2 list-none">
                        <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                            <span><strong>New</strong>: a lead came in (Facebook form, website, WhatsApp). Assign it to a counselor or customer service.</span></li>
                        <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                            <span><strong>First call / WhatsApp</strong>, then set the status from what happened:
                                spoke to them → <strong>Contacted</strong>;
                                no answer or call again later → <strong>Follow-up</strong> (a next follow-up date is required);
                                no WhatsApp → <strong>No WhatsApp</strong>;
                                wrong number or not interested → <strong>Closed</strong> (write the reason).</span></li>
                        <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-cyan-600 text-white text-xs font-bold flex items-center justify-center">3</span>
                            <span><strong>Automatic</strong>, don't set these by hand: <strong>Account Created</strong> (they made an account) →
                                <strong>Profile · Payment Pending</strong> (profile made, fee not paid yet) → <strong>Verified</strong> (fee confirmed).</span></li>
                        <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-gray-600 text-white text-xs font-bold flex items-center justify-center">4</span>
                            <span><strong>Closed</strong>: work finished, or the lead is to be shut.</span></li>
                        <li class="flex gap-2"><span class="shrink-0 w-6 h-6 rounded-full bg-red-600 text-white text-xs font-bold flex items-center justify-center">5</span>
                            <span><strong>Every day</strong>: open the red <strong>📞 Calls Due Today</strong> card (the red number on the Leads menu is the same list).
                                Call each one, then either set a new follow-up date or change the status. That is how the number goes down.</span></li>
                    </ol>
                    <p class="text-xs text-gray-500 bg-white rounded-lg p-2 border border-teal-100">
                        <strong>Follow-up</strong> (status) = we still need to reach this person.
                        <strong>Calls Due Today</strong> = any open lead whose follow-up date is today or earlier, whatever its status.
                        So the two numbers are different on purpose.
                    </p>
                </div>
            </details>

            {{-- "Lead for" cards (owner, 6 Dec 2026): how many leads each
                 module has, within the other filters; tap one to see only it. --}}
            {{-- Audit L1 (25 Dec 2026): on phones these scroll sideways in one row instead of 4 rows. --}}
            <div class="flex sm:grid sm:grid-cols-4 lg:grid-cols-7 gap-2 sm:gap-3 overflow-x-auto pb-1 -mx-1 px-1 snap-x">
                <a href="{{ route('admin.leads.index', request()->except(['interest', 'page'])) }}"
                   class="flex-shrink-0 min-w-[92px] snap-start rounded-lg shadow-sm p-2 sm:p-3 text-center bg-white hover:bg-gray-50 {{ request()->filled('interest') ? '' : 'ring-2 ring-gray-700' }}">
                    <p class="text-xl font-bold text-gray-800">{{ array_sum($interestCounts) }}</p>
                    <p class="text-xs text-gray-500">All leads</p>
                </a>
                @foreach (\App\Models\Lead::INTERESTS as $value => [$label, $bg, $fg])
                <a href="{{ route('admin.leads.index', array_merge(request()->except(['interest', 'page']), ['interest' => $value])) }}"
                   class="flex-shrink-0 min-w-[92px] snap-start rounded-lg shadow-sm p-2 sm:p-3 text-center hover:opacity-90 {{ request('interest') === $value ? 'ring-2 ring-gray-700' : '' }}"
                   style="background: {{ $bg }}">
                    <p class="text-xl font-bold" style="color: {{ $fg }}">{{ $interestCounts[$value] ?? 0 }}</p>
                    <p class="text-xs" style="color: {{ $fg }}">{{ $label }}</p>
                </a>
                @endforeach
            </div>
            @if (collect(request()->except(['page', 'sort']))->filter(fn ($v) => filled($v))->isNotEmpty())
                <p class="text-xs text-gray-500 -mt-3">Numbers below follow the filters you picked. <a href="{{ route('admin.leads.index') }}" class="text-teal-700 underline">Clear filters</a></p>
            @endif

            <div class="hidden sm:grid grid-cols-2 sm:grid-cols-5 gap-3">
                {{-- One card per lead status (desktop; phones use the chip row below, audit L1), in order (Lead::STATUSES); counts and links keep the other filters. --}}
                @foreach (\App\Models\Lead::STATUSES as $key => $st)
                <a href="{{ route('admin.leads.index', array_merge(request()->except(['status', 'page']), ['status' => [$key]])) }}" class="bg-white rounded-lg shadow-sm p-3 text-center hover:bg-gray-50">
                    <p class="text-xl font-bold" style="color:{{ $st['fg'] === '#ffffff' ? $st['bg'] : $st['fg'] }}">{{ $stats[$key] ?? 0 }}</p>
                    <p class="text-xs text-gray-500">{{ $st['label'] }}</p>
                </a>
                @endforeach
                <a href="{{ route('admin.leads.index', array_merge(request()->except(['follow_ups_due', 'page']), ['follow_ups_due' => 1])) }}" class="bg-white rounded-lg shadow-sm p-3 text-center hover:bg-gray-50 {{ request()->boolean('follow_ups_due') ? 'ring-2 ring-red-300' : '' }}">
                    {{-- Renamed from "Follow-ups Due" (owner, 22 Dec 2026): it was
                         mixed up with the "Follow-up" status. This counts every
                         open lead whose next follow-up date has come, any status. --}}
                    <p class="text-xl font-bold text-red-600">{{ $stats['follow_ups_due'] }}</p>
                    <p class="text-xs text-gray-500">📞 Calls Due Today</p>
                    <p class="text-[10px] text-gray-400 leading-tight">follow-up date today or earlier, any status</p>
                </a>
                {{-- Renamed from "Payment Due" (owner, 21 Nov 2026) — this is
                     a matchmaking PACKAGE payment awaiting review
                     (package_payment_status), a different thing from the
                     Nikah verification-fee "Pending Payment" card above; the
                     old shared name made the two easy to mix up. --}}
                <a href="{{ route('admin.leads.index', array_merge(request()->except(['payment_status', 'page']), ['payment_status' => 'submitted'])) }}" class="bg-white rounded-lg shadow-sm p-3 text-center hover:bg-gray-50">
                    <p class="text-xl font-bold text-pink-600">{{ $stats['payment_due'] }}</p>
                    <p class="text-xs text-gray-500">Package Payment Due</p>
                </a>
            </div>

            {{-- Status chips (owner, 12 Nov 2026): colour per status, count, one tap = only that status.
                 Ticking several in the form below filters by all of them together. --}}
            <div class="bg-white p-2 sm:p-3 rounded-lg shadow-sm">
                <div class="flex flex-nowrap sm:flex-wrap gap-2 overflow-x-auto pb-1">
                    <a href="{{ route('admin.leads.index', array_merge(request()->except(['follow_ups_due', 'page']), ['follow_ups_due' => 1])) }}"
                       class="sm:hidden flex-shrink-0 whitespace-nowrap text-xs font-bold px-3 py-2 rounded-full bg-red-50 text-red-700 border-2 {{ request()->boolean('follow_ups_due') ? 'border-red-600' : 'border-transparent' }}">📞 Calls today · {{ $stats['follow_ups_due'] }}</a>
                    <a href="{{ route('admin.leads.index', request()->except(['status', 'page'])) }}"
                       class="flex-shrink-0 whitespace-nowrap text-xs font-semibold px-3 py-2 sm:py-1.5 rounded-full border {{ empty($statuses) ? 'border-gray-700' : 'border-gray-200' }}"
                       style="background:#ffffff;color:#1f2937">All · {{ array_sum($statusCounts) }}</a>
                    @foreach (\App\Models\Lead::STATUSES as $value => $st)
                    <a href="{{ route('admin.leads.index', array_merge(request()->except(['status', 'page']), ['status' => [$value]])) }}"
                       class="flex-shrink-0 whitespace-nowrap text-xs font-semibold px-3 py-2 sm:py-1.5 rounded-full border-2 {{ in_array($value, $statuses, true) ? '' : 'border-transparent' }}"
                       style="{{ \App\Models\Lead::statusStyle($value) }};{{ in_array($value, $statuses, true) ? 'border-color:#111827' : '' }}"
                       title="{{ $st['auto'] ? 'System sets this automatically from the account/profile' : 'Set by staff' }}">
                        {{ $st['label'] }} · {{ $statusCounts[$value] ?? 0 }}
                    </a>
                    @endforeach
                </div>
            </div>

            @php $hasFilters = collect(request()->except(['page', 'sort', 'status', 'interest', 'follow_ups_due']))->filter(fn ($v) => filled($v))->isNotEmpty(); @endphp
            <div x-data="{ f: window.innerWidth >= 768 || @js($hasFilters) }">
            <button type="button" @click="f = !f" class="md:hidden w-full flex items-center justify-between bg-white rounded-lg shadow-sm px-4 py-3 text-sm font-semibold text-gray-700">
                <span>🔎 Search &amp; filters {{ $hasFilters ? '(on)' : '' }}</span><span x-text="f ? '▲' : '▼'"></span>
            </button>
            <form x-show="f" x-cloak method="GET" class="bg-white p-4 rounded-lg shadow-sm flex flex-wrap gap-3 items-end mt-2 md:mt-0">
                <div>
                    <label class="text-xs text-gray-500">Search (name, phone, email)</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="border-gray-300 rounded text-sm block w-56">
                </div>
                <details class="relative" {{ count($statuses) > 1 ? 'open' : '' }}>
                    <summary class="text-xs text-gray-500 cursor-pointer select-none">Status ({{ $statuses ? count($statuses) . ' selected' : 'All' }}) ▾</summary>
                    <div class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1 bg-white border border-gray-200 rounded p-2">
                        @foreach (\App\Models\Lead::statusOptions() as $value => $label)
                        <label class="flex items-center gap-1.5 text-xs">
                            <input type="checkbox" name="status[]" value="{{ $value }}" {{ in_array($value, $statuses, true) ? 'checked' : '' }} class="rounded">
                            <span class="px-1.5 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($value) }}">{{ $label }}</span>
                        </label>
                        @endforeach
                    </div>
                </details>
                <div>
                    <label class="text-xs text-gray-500">Sort</label>
                    <select name="sort" class="border-gray-300 rounded text-sm block">
                        <option value="priority" {{ $sort === 'priority' ? 'selected' : '' }}>Priority (follow-ups due, then status)</option>
                        <option value="newest" {{ $sort === 'newest' ? 'selected' : '' }}>Newest first</option>
                        <option value="follow_up" {{ $sort === 'follow_up' ? 'selected' : '' }}>Follow-up date</option>
                    </select>
                </div>
                <div class="w-full sm:w-auto">
                    <label class="text-xs text-gray-500">City</label>
                    {{-- A-Z, and capped width: cities are typed by people (some type a whole address), so a long one used to stretch the field off the screen on phones. --}}
                    <select name="city" class="border-gray-300 rounded text-sm block w-full sm:w-56 max-w-full">
                        <option value="">All Cities</option>
                        @foreach ($cities as $c)
                        <option value="{{ $c->city }}" {{ request('city') === $c->city ? 'selected' : '' }}>{{ \Illuminate\Support\Str::limit($c->city, 28) }} ({{ $c->open_count }} open)</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Assigned To</label>
                    <select name="assigned_to" class="border-gray-300 rounded text-sm block">
                        <option value="">Anyone</option>
                        <option value="none" {{ request('assigned_to') === 'none' ? 'selected' : '' }}>Unassigned</option>
                        @foreach ($matchmakers as $mm)
                        <option value="{{ $mm->id }}" {{ (string) request('assigned_to') === (string) $mm->id ? 'selected' : '' }}>{{ $mm->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Package Payment</label>
                    <select name="payment_status" class="border-gray-300 rounded text-sm block">
                        <option value="">Any</option>
                        <option value="submitted" {{ request('payment_status') === 'submitted' ? 'selected' : '' }}>Awaiting Review</option>
                        <option value="confirmed" {{ request('payment_status') === 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                        <option value="rejected" {{ request('payment_status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Lead for</label>
                    <select name="interest" class="border-gray-300 rounded text-sm block">
                        <option value="">All</option>
                        @foreach (\App\Models\Lead::INTERESTS as $value => $i)
                        <option value="{{ $value }}" {{ request('interest') === $value ? 'selected' : '' }}>{{ $i[0] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Created in</label>
                    <select name="origin" class="border-gray-300 rounded text-sm block">
                        <option value="">Anywhere</option>
                        @foreach (\App\Models\Lead::ORIGINS as $value => $label)
                        <option value="{{ $value }}" {{ request('origin') === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="flex items-center gap-1.5 text-sm text-gray-600 pb-2">
                    <input type="checkbox" name="my_leads" value="1" {{ request('my_leads') ? 'checked' : '' }} class="rounded"> My leads only
                </label>
                <button class="bg-gray-800 text-white text-sm px-4 py-2 rounded">Filter</button>
                <a href="{{ route('admin.leads.index') }}" class="text-sm text-gray-500 px-2">Reset</a>
            </form>
            </div>

            {{-- Bulk City-wise Assignment (SEO Agent backlog #1, 15 Nov 2026):
                 checkbox-select leads below (any filter, but typically a
                 City-filtered page), pick an eligible counselor from the
                 picker that opens, and move the whole batch in one submit —
                 see Admin\LeadController::bulkAssign()/counselorsForAssignment(). --}}
            <div x-data="{
                    selected: [],
                    all: @js($leads->pluck('id')),
                    showAssignModal: false,
                    counselors: [],
                    loadingCounselors: false,
                    counselorId: '',
                    reassign: false,
                    openAssignModal() {
                        this.showAssignModal = true;
                        this.counselorId = '';
                        this.loadingCounselors = true;
                        fetch('{{ route('admin.leads.counselors-for-assignment') }}?city=' + encodeURIComponent(@js(request('city') ?? '')))
                            .then(r => r.json())
                            .then(data => { this.counselors = data.counselors || []; })
                            .catch(() => { this.counselors = []; })
                            .finally(() => { this.loadingCounselors = false; });
                    },
                 }">
                <form id="leads-bulk-assign-form" method="POST" action="{{ route('admin.leads.bulk-assign') }}">
                    @csrf
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="lead_ids[]" :value="id">
                    </template>
                    <input type="hidden" name="counselor_id" x-model="counselorId">
                    <input type="hidden" name="reassign" :value="reassign ? 1 : 0">
                </form>

                <div class="flex items-center justify-between mb-2" x-show="all.length > 0">
                    <label class="flex items-center gap-2 text-xs text-gray-500 cursor-pointer select-none">
                        <input type="checkbox" class="rounded border-gray-300"
                            @change="selected = $event.target.checked ? [...all] : []"
                            :checked="selected.length === all.length && all.length > 0">
                        Select all on this page
                    </label>
                    <button type="button" @click="openAssignModal()" x-show="selected.length > 0" x-cloak
                        class="text-white text-xs font-semibold px-3 py-1.5 rounded-lg hover:opacity-90" style="background:#0d6b6b">
                        👤 Assign Selected (<span x-text="selected.length"></span>) to Counselor
                    </button>
                </div>

                {{-- Assign modal --}}
                <div x-show="showAssignModal" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4" @keydown.escape.window="showAssignModal = false">
                    <div class="bg-white rounded-lg shadow-xl w-full max-w-md p-5" @click.outside="showAssignModal = false">
                        <h3 class="font-semibold text-gray-800 mb-1">Assign <span x-text="selected.length"></span> lead(s)</h3>
                        <p class="text-xs text-gray-400 mb-3">Eligible counselors (Training or further along, not deactivated) — same city first, then nearby.</p>

                        <div x-show="loadingCounselors" class="text-sm text-gray-400 py-4 text-center">Loading eligible counselors…</div>
                        <div x-show="!loadingCounselors && counselors.length === 0" class="text-sm text-gray-400 py-4 text-center">No eligible counselor found.</div>

                        <div class="space-y-1 max-h-64 overflow-y-auto" x-show="!loadingCounselors">
                            <template x-for="c in counselors" :key="c.id">
                                <label class="flex items-center justify-between gap-2 p-2 rounded border"
                                    :class="(!c.has_app_access || c.at_cap) ? 'border-gray-100 opacity-50 cursor-not-allowed' : (counselorId == c.id ? 'border-teal-500 ring-1 ring-teal-500 cursor-pointer' : 'border-gray-100 hover:bg-gray-50 cursor-pointer')">
                                    <span class="flex items-center gap-2 min-w-0">
                                        <input type="radio" name="counselor_id_radio" :value="c.id" x-model="counselorId" :disabled="!c.has_app_access || c.at_cap">
                                        <span class="min-w-0">
                                            <span class="font-medium text-gray-800" x-text="c.name"></span>
                                            <span class="block text-xs" :class="(c.has_app_access && !c.at_cap) ? 'text-gray-400' : 'text-amber-600'">
                                                <template x-if="c.has_app_access && !c.at_cap">
                                                    <span><span x-text="c.city || 'City unknown'"></span> · <span x-text="c.stage"></span> · <span x-text="c.open_leads"></span><span x-text="c.lead_cap !== null ? '/' + c.lead_cap : ''"></span> open</span>
                                                </template>
                                                <template x-if="!c.has_app_access || c.at_cap">
                                                    <span><span x-text="c.stage"></span> — <span x-text="c.ineligible_reason"></span></span>
                                                </template>
                                            </span>
                                        </span>
                                    </span>
                                    <span x-show="c.has_app_access && !c.at_cap && c.same_city" class="text-[10px] font-semibold text-teal-600 bg-teal-50 px-1.5 py-0.5 rounded-full whitespace-nowrap">Same city</span>
                                    <span x-show="c.has_app_access && !c.at_cap && !c.same_city && c.same_province" class="text-[10px] font-semibold text-blue-600 bg-blue-50 px-1.5 py-0.5 rounded-full whitespace-nowrap">Nearby</span>
                                </label>
                            </template>
                        </div>

                        <label class="flex items-center gap-1.5 text-xs text-gray-500 mt-3">
                            <input type="checkbox" x-model="reassign" class="rounded">
                            Also reassign leads already assigned to someone else
                        </label>

                        <div class="flex justify-end gap-2 mt-4">
                            {{-- Owner 23 Dec 2026: take the selected leads back from whoever has them. --}}
                            <button type="button" class="mr-auto text-white text-sm font-semibold px-3 py-2 rounded-lg hover:opacity-90" style="background:#b91c1c"
                                @click="if (confirm('Unassign ' + selected.length + ' lead(s)? They will show under Assigned To > Unassigned.')) { counselorId = 'none'; $nextTick(() => document.getElementById('leads-bulk-assign-form').submit()); }">
                                Unassign
                            </button>
                            <button type="button" @click="showAssignModal = false" class="text-sm text-gray-500 px-3 py-1.5">Cancel</button>
                            <button type="submit" form="leads-bulk-assign-form" :disabled="!counselorId" class="disabled:opacity-40 text-white text-sm font-semibold px-4 py-2 rounded-lg" style="background:#0d6b6b">Assign</button>
                        </div>
                    </div>
                </div>

            {{-- Phones (owner, 7 Dec 2026): one card per lead. --}}
            <div class="md:hidden space-y-2">
                @forelse ($leads as $lead)
                @php
                    $followUpDue = $lead->next_follow_up_at && $lead->next_follow_up_at->lte(today()) && ! in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES);
                    $facts = $lead->cardFacts();
                    $place = collect([$lead->city ? \Illuminate\Support\Str::limit($lead->city, 24) : null, $facts['who'], $lead->source ? ucfirst($lead->source) : null])->filter()->implode(' · ');
                @endphp
                <div class="bg-white rounded-xl shadow-sm p-3 {{ $followUpDue ? 'ring-1 ring-red-300 bg-red-50' : '' }}">
                    <div class="flex items-start gap-2">
                        <input type="checkbox" value="{{ $lead->id }}" x-model="selected" class="rounded border-gray-300 mt-1">
                        <div class="flex-1 min-w-0">
                            <a href="{{ route('admin.leads.show', $lead) }}" class="font-semibold text-gray-900 hover:underline">{{ $lead->name }}</a>
                            <div class="flex flex-wrap gap-1 mt-1">
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::interestStyle($lead->interest) }}">{{ \App\Models\Lead::interestLabel($lead->interest) }}</span>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status) }}</span>
                                @if ($lead->package_payment_status === 'submitted')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-purple-100 text-purple-700">💵 Payment Due</span>@endif
                                @if ($facts['gender'])<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $facts['gender'] === 'Aurat' ? 'bg-pink-50 text-pink-700' : 'bg-sky-50 text-sky-700' }}">{{ $facts['gender'] }}</span>@endif
                                @if ($facts['fee'] === 'today')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-600 text-white">💵 Aaj fee</span>
                                @elseif ($facts['fee'] === 'week')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-800">💵 Is hafte fee</span>@endif
                            </div>
                            <x-lead-stage :lead="$lead" :actions="false" class="mt-2" />
                            <x-lead-profile-links :lead="$lead" class="mt-2" />
                        </div>
                    </div>
                    <div class="mt-2 text-sm text-gray-600">
                        @if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else{{ $lead->email ?: '—' }}@endif
                    </div>
                    @if ($place)<div class="mt-1 text-xs text-gray-600">📍 {{ $place }}</div>@endif
                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-gray-500">
                        <span>👤 {{ $lead->assignedTo?->name ?? 'Unassigned' }}</span>
                        <span class="{{ $followUpDue ? 'text-red-600 font-semibold' : '' }}">📅 {{ $lead->next_follow_up_at?->format('d M') ?? '—' }}{{ $followUpDue ? ' · due' : '' }}</span>
                        @if ((int) $lead->follow_up_count > 0)<span class="{{ (int) $lead->follow_up_count >= 3 ? 'text-red-600 font-semibold' : '' }}">🔁 {{ (int) $lead->follow_up_count }}/3</span>@endif
                        <span>🕒 {{ $lead->created_at?->format('d M Y') }}</span>
                    </div>
                    @if ($facts['last_note'])<div class="mt-1 text-xs text-gray-500 italic truncate">📝 {{ \Illuminate\Support\Str::limit($facts['last_note'], 80) }}</div>@endif
                </div>
                @empty
                <p class="bg-white rounded-xl p-6 text-center text-gray-400">No leads match your filters.</p>
                @endforelse
            </div>

            <div class="hidden md:block bg-white rounded-lg shadow-sm overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left"></th>
                            <th class="px-4 py-3 text-left">Name</th>
                            <th class="px-4 py-3 text-left">Contact</th>
                            <th class="px-4 py-3 text-left">Lead for · From</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">Assigned</th>
                            <th class="px-4 py-3 text-left">Follow-up</th>
                            <th class="px-4 py-3 text-left">Package</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($leads as $lead)
                        @php($followUpDue = $lead->next_follow_up_at && $lead->next_follow_up_at->lte(today()) && ! in_array($lead->status, \App\Models\Lead::NO_FOLLOW_UP_STATUSES))
                        <tr class="{{ $followUpDue ? 'bg-red-50 hover:bg-red-100' : 'hover:bg-gray-50' }} cursor-pointer" onclick="(event.ctrlKey || event.metaKey) ? window.open('{{ route('admin.leads.show', $lead) }}', '_blank') : (window.location = '{{ route('admin.leads.show', $lead) }}')" onauxclick="if (event.button === 1) window.open('{{ route('admin.leads.show', $lead) }}', '_blank')">
                            <td class="px-4 py-3" onclick="event.stopPropagation()">
                                <input type="checkbox" value="{{ $lead->id }}" x-model="selected" class="rounded border-gray-300">
                            </td>
                            <td class="px-4 py-3">
                                {{-- A real link (6 Dec 2026): right-click / Ctrl+click opens the lead in a new tab. --}}
                                <a href="{{ route('admin.leads.show', $lead) }}" onclick="event.stopPropagation()" class="font-medium text-gray-800 hover:text-teal-700 hover:underline">{{ $lead->name }}</a>
                                @if ($lead->isConverted())
                                <span class="text-xs text-green-600">✓ Has profile</span>
                                {{-- Owner (30 Nov 2026): the profile's own state next to it — Verified / Pending / Rejected, plus fee due. --}}
                                @php($p = $lead->nikahProfile)
                                @if ($p)
                                    @php($v = ['verified' => ['Verified', '#059669', '#ffffff'], 'rejected' => ['Rejected', '#fee2e2', '#b91c1c']][$p->verification_status] ?? ['Pending', '#fef3c7', '#92400e'])
                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full ml-1" style="background:{{ $v[1] }};color:{{ $v[2] }}">{{ $v[0] }}</span>
                                    @if ($p->verification_status !== 'verified' && in_array($p->payment_status, ['unpaid', 'rejected'], true) && (float) $p->applicableVerificationFee() > 0)
                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full ml-1" style="background:#ffedd5;color:#9a3412">Fee due</span>
                                    @elseif ($p->payment_status === 'submitted')
                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full ml-1" style="background:#e0e7ff;color:#3730a3">Fee sent</span>
                                    @endif
                                @else
                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full ml-1" style="background:#f3f4f6;color:#6b7280">Profile deleted</span>
                                @endif
                                @endif
                                <x-lead-stage :lead="$lead" :actions="false" class="mt-1.5" />
                                <x-lead-profile-links :lead="$lead" class="mt-1.5" />
                            </td>
                            {{-- Same 💬 WhatsApp link + copy icon as the Nikah profile pages; stopPropagation keeps a tap on
                                 them from also opening the lead (the whole row is a link). --}}
                            <td class="px-4 py-3 text-gray-600 whitespace-nowrap" onclick="event.stopPropagation()">
                                @if ($lead->phone)
                                <x-phone-actions :phone="$lead->phone" :lead="$lead" />
                                @else
                                {{ $lead->email ?: '—' }}
                                @endif
                            </td>
                            {{-- Owner (5 Dec 2026): what the lead is for, where and when it was created, and by whom. --}}
                            <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">
                                <span class="font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::interestStyle($lead->interest) }}">{{ \App\Models\Lead::interestLabel($lead->interest) }}</span>
                                <span class="block mt-1">{{ \App\Models\Lead::originLabel($lead->origin) ?? '—' }} · <span class="capitalize">{{ $lead->source }}</span></span>
                                <span class="block text-gray-400" title="Created by {{ $lead->createdBy?->name ?? '—' }}">{{ $lead->created_at?->format('d M Y, g:i a') }}@if ($lead->createdBy) · {{ \Illuminate\Support\Str::limit($lead->createdBy->name, 18) }}@endif</span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="text-xs px-2 py-1 rounded-full font-semibold whitespace-nowrap" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">
                                    {{ \App\Models\Lead::statusLabel($lead->status) }}
                                </span>
                                {{-- Matchmaking-process journey, independent of the lifecycle
                                     status above — a quick-glance read of how far this lead
                                     has actually moved through requirements → shortlist →
                                     consent → proposal → match, computed as EXISTS/COUNT
                                     columns on the query above (no per-row queries here). --}}
                                <div class="flex flex-wrap gap-1 mt-1">
                                    @if ($lead->has_matched_proposal)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-pink-100 text-pink-700 font-semibold">💍 Matched</span>
                                    @elseif ($lead->has_sent_batch)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-semibold">📤 Proposal Sent</span>
                                    @elseif ($lead->has_participation_consent)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-teal-100 text-teal-700 font-semibold">✅ Consent Given</span>
                                    @elseif ($lead->shortlist_items_count > 0)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 font-semibold">📝 Shortlisted ({{ $lead->shortlist_items_count }})</span>
                                    @elseif ($lead->requirement_exists)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-gray-100 text-gray-600 font-semibold">📋 Requirements Set</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-500">{{ $lead->assignedTo?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs {{ $lead->next_follow_up_at && $lead->next_follow_up_at->isPast() ? 'text-red-600 font-semibold' : 'text-gray-400' }}">
                                {{ $lead->next_follow_up_at?->format('d M Y') ?? '—' }}
                                @if ($followUpDue)
                                <span class="block text-[10px] uppercase tracking-wide">due</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-500">
                                {{ $lead->nikahPackage?->name ?? '—' }}
                                @if ($lead->package_payment_status === 'submitted')
                                <span class="block mt-1 text-purple-700 bg-purple-100 px-1.5 py-0.5 rounded-full text-[11px] font-semibold w-fit">💵 Payment Due</span>
                                @elseif ($lead->package_payment_status === 'rejected')
                                <span class="block mt-1 text-red-700 bg-red-100 px-1.5 py-0.5 rounded-full text-[11px] font-semibold w-fit">Payment Rejected</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-gray-400">No leads match your filters.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            </div>

            {{ $leads->links() }}
        </div>
    </div>
</x-admin-layout>
