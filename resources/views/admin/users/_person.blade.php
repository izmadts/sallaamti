{{-- Person 360 (owner, 25 Dec 2026 audit P1): one person, every part of Sallaamti, one page.
     Expects $user and $person (UserManagementController::show). --}}
@php
    $lead = $person['lead'];
    $tabs = [
        'nikah' => '💍 Nikah',
        'courses' => '📖 Courses (' . $person['enrollments']->count() . ')',
        'payments' => '💳 Payments',
        'activity' => '🗂️ Activity',
    ];
@endphp
<div class="bg-white rounded-xl shadow-sm overflow-hidden" x-data="{ tab: 'nikah' }">
    {{-- Header strip --}}
    <div class="p-4 sm:p-6 flex flex-wrap items-center gap-4 border-b">
        <img src="{{ $user->avatarUrl() }}" class="w-14 h-14 rounded-full object-cover" alt="">
        <div class="flex-1 min-w-0">
            <p class="text-lg font-bold text-gray-800">{{ $user->name }}</p>
            <p class="text-sm text-gray-500">
                @if ($user->phone)<x-phone-actions :phone="$user->phone" />@endif
                {{ $user->email ? '· ' . $user->email : '' }}
            </p>
            <div class="flex flex-wrap gap-1.5 mt-1 text-xs font-semibold">
                @foreach ($user->roles as $r)<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ ucfirst(str_replace('_', ' ', $r->name)) }}</span>@endforeach
                @if ($person['level'])<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">⭐ Level {{ $person['level'] }}</span>@endif
                <span class="px-2 py-0.5 rounded-full {{ $user->is_active ?? true ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700' }}">{{ ($user->is_active ?? true) ? 'Active' : 'Deactivated' }}</span>
                <span class="px-2 py-0.5 rounded-full bg-gray-50 text-gray-500">Joined {{ $user->created_at?->format('d M Y') }}</span>
                @if ($person['messages_unread'])
                    <a href="{{ route('admin.support-messages.show', $user) }}" class="px-2 py-0.5 rounded-full bg-blue-600 text-white">💬 {{ $person['messages_unread'] }} unread</a>
                @endif
            </div>
        </div>
        <a href="{{ route('admin.support-messages.show', $user) }}" class="text-sm font-semibold text-white bg-teal-700 hover:bg-teal-800 px-4 py-2 rounded-lg">💬 Message</a>
    </div>

    {{-- Tabs --}}
    <div class="flex overflow-x-auto border-b text-sm font-semibold">
        @foreach ($tabs as $key => $label)
            <button type="button" @click="tab = '{{ $key }}'" class="whitespace-nowrap px-4 py-3 border-b-2 transition"
                :class="tab === '{{ $key }}' ? 'border-teal-600 text-teal-700' : 'border-transparent text-gray-500 hover:text-gray-700'">{{ $label }}</button>
        @endforeach
    </div>

    <div class="p-4 sm:p-6">
        {{-- NIKAH --}}
        <div x-show="tab === 'nikah'" class="space-y-3">
            @if ($user->nikahProfile)
                <x-admin-profile-summary :profile="$user->nikahProfile" />
            @else
                <p class="text-sm text-gray-500">No Nikah profile.</p>
            @endif
            @if ($lead)
                <div class="rounded-xl border p-4 flex flex-wrap items-center justify-between gap-2">
                    <div class="text-sm">
                        <p class="font-semibold text-gray-800">📞 Lead #{{ $lead->id }}
                            <span class="ml-1 text-[11px] font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status) }}</span>
                        </p>
                        <p class="text-gray-500">Counselor: {{ $lead->assignedTo?->name ?? 'Unassigned' }} · Next call {{ $lead->next_follow_up_at?->format('d M') ?? '—' }}</p>
                    </div>
                    <a href="{{ route('admin.leads.show', $lead) }}" class="text-sm font-semibold text-white bg-pink-700 hover:bg-pink-800 px-4 py-2 rounded-lg">Open lead →</a>
                </div>
            @else
                <p class="text-sm text-gray-400">No lead found for this phone/email.</p>
            @endif
        </div>

        {{-- COURSES --}}
        <div x-show="tab === 'courses'" x-cloak class="space-y-2">
            @forelse ($person['enrollments'] as $en)
                @php $cert = $person['certificates']->firstWhere('course_id', $en->course_id); @endphp
                <div class="flex flex-wrap justify-between items-center gap-2 rounded-lg border px-3 py-2 text-sm">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-800" dir="auto">{{ $en->course?->title ?? 'Course #' . $en->course_id }}</p>
                        <p class="text-xs text-gray-500">{{ ucfirst((string) $en->course?->track) }} · started {{ $en->created_at?->format('d M Y') }}</p>
                    </div>
                    <span class="text-xs font-semibold px-2 py-1 rounded-full {{ $cert ? 'bg-amber-100 text-amber-800' : ($en->completed_at ? 'bg-green-100 text-green-800' : 'bg-blue-50 text-blue-700') }}">
                        {{ $cert ? '🏅 Certificate' : ($en->completed_at ? '✅ Finished' : '📖 Learning') }}
                    </span>
                </div>
            @empty
                <p class="text-sm text-gray-400">Not enrolled in any course.</p>
            @endforelse
            @if ($person['quran_admissions']->isNotEmpty())
                <p class="text-xs font-semibold text-gray-400 uppercase pt-3">Live Quran classes</p>
                @foreach ($person['quran_admissions'] as $ad)
                    <p class="text-sm">🎥 {{ $ad->course?->title }} · {{ $ad->student_name }} · <span class="font-semibold">{{ ucfirst($ad->status) }}</span></p>
                @endforeach
            @endif
        </div>

        {{-- PAYMENTS --}}
        <div x-show="tab === 'payments'" x-cloak class="space-y-4 text-sm">
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase mb-1">Nikah verification fee</p>
                <p>{{ $user->nikahProfile ? ucfirst((string) ($user->nikahProfile->payment_status ?: 'unpaid')) . ($user->nikahProfile->payment_amount ? ' · Rs ' . number_format($user->nikahProfile->payment_amount) : '') : '—' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase mb-1">Certificate fees</p>
                @forelse ($person['course_fees'] as $f)
                    <p>🎓 {{ $f->course?->title }} · Rs {{ number_format($f->amount) }} · <span class="font-semibold">{{ ucfirst($f->status) }}</span></p>
                @empty
                    <p class="text-gray-400">None.</p>
                @endforelse
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase mb-1">Donations (private, admin only)</p>
                @forelse ($person['donations'] as $d)
                    <p>💝 {{ $d->created_at?->format('d M Y') }} · Rs {{ number_format($d->amount) }} · <span class="font-semibold">{{ ucfirst($d->payment_status) }}</span></p>
                @empty
                    <p class="text-gray-400">None.</p>
                @endforelse
            </div>
        </div>

        {{-- ACTIVITY --}}
        <div x-show="tab === 'activity'" x-cloak class="space-y-4 text-sm">
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase mb-1">Q&amp;A</p>
                @forelse ($person['questions'] as $q)
                    <p>❓ {{ \Illuminate\Support\Str::limit($q->question, 90) }} · <span class="font-semibold">{{ ucfirst($q->status) }}</span></p>
                @empty
                    <p class="text-gray-400">No questions.</p>
                @endforelse
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase mb-1">Family counseling</p>
                @forelse ($person['counseling'] as $b)
                    <p>💑 {{ $b->created_at?->format('d M Y') }} · <span class="font-semibold">{{ ucfirst(str_replace('_', ' ', $b->status)) }}</span></p>
                @empty
                    <p class="text-gray-400">No bookings.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
