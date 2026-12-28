@props(['profile', 'actions' => true])
{{-- One-glance Nikah profile card for admin pages (lead page, user page).
     Owner, 25 Dec 2026 audit L5/P1: related details on the same page, no running between pages.
     Owner, 29 Dec 2026: counselors / customer service see the same card on
     their client page with :actions="false" (no admin buttons). --}}
@php
    $p = $profile;
    $u = $p->user;
    $guide = rescue(fn () => \App\Support\NikahScore::guideFor($p), null, false);
    $ver = [
        'verified' => ['✅ Verified', 'bg-green-100 text-green-800'],
        'rejected' => ['⛔ Rejected', 'bg-red-100 text-red-700'],
    ][$p->verification_status] ?? ['⏳ ' . ucfirst((string) ($p->verification_status ?: 'pending')), 'bg-yellow-100 text-yellow-800'];
    $pay = [
        'confirmed' => ['💵 Fee confirmed', 'bg-green-100 text-green-800'],
        'submitted' => ['🧾 Receipt to check', 'bg-amber-100 text-amber-800'],
        'rejected' => ['❌ Receipt rejected', 'bg-red-100 text-red-700'],
    ][$p->payment_status] ?? ['💳 Fee not paid', 'bg-gray-100 text-gray-700'];
@endphp
<div {{ $attributes->merge(['class' => 'bg-white rounded-xl shadow-sm p-4 border-l-4 border-teal-600']) }}>
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <p class="font-bold text-gray-800">💍 Nikah profile #{{ $p->id }}
                <span class="font-normal text-gray-500 text-sm">· {{ $p->age ? $p->age . ' yrs' : '—' }} · {{ ucfirst((string) $u?->gender) ?: '—' }} · {{ $p->city ?: '—' }}</span>
            </p>
            <p class="text-xs text-gray-500 mt-0.5">
                {{ $p->marital_status ? ucfirst(str_replace('_', ' ', $p->marital_status)) : '—' }}
                · {{ $p->education ?: '—' }} · {{ $p->profession ?: '—' }}
                · Joined {{ $p->created_at?->format('d M Y') }}
                @if ($p->last_active_at) · Active {{ $p->last_active_at->diffForHumans() }} @endif
            </p>
        </div>
        @if ($guide)
            <div class="text-center bg-teal-50 rounded-lg px-3 py-1">
                <p class="text-xl font-bold text-teal-700 leading-none">{{ $guide['score'] }}<span class="text-xs text-gray-400">/{{ $guide['max'] }}</span></p>
                <p class="text-[10px] text-teal-800">Sallaamti Score</p>
            </div>
        @endif
    </div>

    <div class="flex flex-wrap gap-1.5 mt-3 text-xs font-semibold">
        <span class="px-2 py-1 rounded-full {{ $ver[1] }}">{{ $ver[0] }}</span>
        <span class="px-2 py-1 rounded-full {{ $pay[1] }}">{{ $pay[0] }}{{ $p->payment_amount ? ' · Rs ' . number_format($p->payment_amount) : '' }}</span>
        <span class="px-2 py-1 rounded-full {{ $p->is_active ? 'bg-teal-50 text-teal-800' : 'bg-gray-100 text-gray-600' }}">{{ $p->is_active ? '👁 Visible' : '🙈 Hidden' }}</span>
        <span class="px-2 py-1 rounded-full bg-gray-100 text-gray-700">📝 {{ $p->completenessPercentage() }}% complete</span>
        @if ($guide)
            <span class="px-2 py-1 rounded-full bg-purple-50 text-purple-800">📖 {{ $guide['parts'][0]['done'] }}/{{ $guide['parts'][0]['total'] }} Quran courses</span>
        @endif
    </div>

    @if (! $actions)
    <div class="flex flex-wrap gap-2 mt-3">
        <a href="{{ route('matchmaker.nikah.show', $p) }}" class="text-xs font-semibold text-white px-3 py-1.5 rounded-lg hover:opacity-90" style="background: var(--mm-plum, #0d6b6b);">{{ __('db.Full profile') }} →</a>
        @if ($p->payment_status === 'submitted')
        <span class="text-xs text-amber-800 bg-amber-50 px-3 py-1.5 rounded-lg">🧾 {{ __('db.The admin is checking the fee receipt.') }}</span>
        @endif
    </div>
    @else
    <div class="flex flex-wrap gap-2 mt-3">
        <a href="{{ route('admin.nikah.show', $p) }}" class="text-xs font-semibold text-white bg-teal-700 hover:bg-teal-800 px-3 py-1.5 rounded-lg">Full profile →</a>
        @if ($p->payment_status === 'submitted')
            <a href="{{ route('admin.nikah.payments') }}" class="text-xs font-semibold text-white bg-amber-500 hover:bg-amber-600 px-3 py-1.5 rounded-lg">🧾 Check receipt</a>
        @endif
        @if ($p->payment_status === 'confirmed' && $p->verification_status !== 'verified')
            <form method="POST" action="{{ route('admin.nikah.approve', $p) }}">
                @csrf
                <button class="text-xs font-semibold text-white bg-green-600 hover:bg-green-700 px-3 py-1.5 rounded-lg">✅ Verify now</button>
            </form>
        @endif
        @if ($u)
            <a href="{{ route('admin.users.show', $u) }}" class="text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 px-3 py-1.5 rounded-lg">👤 Account</a>
        @endif
    </div>
    @endif
</div>
