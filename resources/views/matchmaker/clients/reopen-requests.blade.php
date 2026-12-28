<x-matchmaker-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">🔓 {{ __('db.My reopen requests') }}</h2>
        <p class="text-sm text-gray-500">{{ __('db.Closed clients you asked to reopen, and the admin\'s answer (last 60 days).') }}</p>
    </x-slot>

    <div class="max-w-4xl mx-auto space-y-4">
        <a href="{{ route('matchmaker.clients.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold hover:underline" style="color: var(--mm-plum);">← {{ __('db.My Clients') }}</a>

        @forelse ($requests as $r)
            @php
                $badge = match ($r->state) {
                    'approved' => ['✓ ' . __('db.Approved'), '#16a34a'],
                    'rejected' => ['✕ ' . __('db.Not approved'), '#dc2626'],
                    'cancelled' => [__('db.Closed'), '#6b7280'],
                    default => ['⏳ ' . __('db.Waiting for the admin'), '#d97706'],
                };
                $canOpen = $r->state === 'approved' && $r->lead && (int) $r->lead->assigned_to === (int) auth()->id();
            @endphp
            <div class="bg-white rounded-xl shadow-sm p-4 border-l-4" style="border-color: {{ $badge[1] }};">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="font-bold text-gray-800">{{ $r->lead?->name ?? '—' }} <span class="text-gray-400 font-normal">#{{ $r->lead_id }}</span></p>
                        <p class="text-sm text-gray-500 font-mono">{{ $r->lead ? \App\Support\LeadGuard::maskPhone($r->lead->phone) : '' }}</p>
                        <p class="text-xs text-gray-400 mt-1">{{ __('db.Asked') }}: {{ $r->created_at?->format('d M Y, h:i A') }}@if ($r->reviewed_at) · {{ __('db.Answered') }}: {{ $r->reviewed_at->format('d M Y, h:i A') }}@endif</p>
                    </div>
                    <span class="text-xs font-bold text-white px-3 py-1 rounded-full" style="background: {{ $badge[1] }};">{{ $badge[0] }}</span>
                </div>
                @if ($r->note)
                    <p class="text-sm text-gray-600 mt-2">📝 {{ $r->note }}</p>
                @endif
                @if ($r->review_note)
                    <p class="text-sm mt-2 rounded-lg px-3 py-2 bg-gray-50 text-gray-700">👤 {{ __('db.Admin') }}: {{ $r->review_note }}</p>
                @endif
                @if ($canOpen)
                    <a href="{{ route('matchmaker.clients.show', $r->lead_id) }}" class="inline-block mt-3 text-white text-sm font-semibold px-4 py-2 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-plum);">{{ __('db.Open client') }} →</a>
                @endif
            </div>
        @empty
            <div class="bg-white rounded-xl shadow-sm p-8 text-center text-gray-500">{{ __('db.You have no reopen requests.') }}</div>
        @endforelse
    </div>
</x-matchmaker-layout>
