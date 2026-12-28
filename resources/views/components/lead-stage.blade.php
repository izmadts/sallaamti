@props(['lead', 'actions' => true])
{{-- Owner, 28 Dec 2026: on every lead, where the client is (no account /
     account made / making the profile / fee pending / fee sent / verified)
     and the next profile step as a button: make the profile (walk-in
     wizard), complete it, or open it. Lead::clientStage(). --}}
@php
    $stage = $lead->clientStage();
    $p = $lead->nikah_profile_id ? $lead->nikahProfile : null;
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-1.5']) }}>
    <span class="inline-flex items-center gap-1 text-xs font-bold px-2.5 py-1 rounded-full shadow-sm" style="background: {{ $stage['bg'] }}; color: {{ $stage['fg'] }};">
        {{ $stage['icon'] }} {{ $stage['label'] }}@if ($stage['percent'] !== null) · {{ $stage['percent'] }}%@endif
    </span>
    @if ($actions)
        @if (! $p)
        <form method="POST" action="{{ route('matchmaker.clients.convert', $lead) }}" class="inline">
            @csrf
            <button class="text-xs font-semibold px-2.5 py-1 rounded-lg text-white shadow-sm hover:-translate-y-0.5 hover:opacity-90 transition" style="background: #be185d"
                onclick="return confirm({{ Js::from(__('db.Start registering :name as a real Sallaamti account? You\'ll continue in the walk-in wizard with their details pre-filled.', ['name' => $lead->name])) }})">
                ➕ {{ __('db.Make profile') }}
            </button>
        </form>
        @else
            @if (in_array($stage['key'], ['making_profile', 'fee_pending', 'rejected'], true))
            <a href="{{ route('matchmaker.clients.profile.edit', $lead) }}" class="text-xs font-semibold px-2.5 py-1 rounded-lg text-white shadow-sm hover:-translate-y-0.5 hover:opacity-90 transition" style="background: #d97706">✏️ {{ __('db.Complete profile') }}</a>
            @endif
            <a href="{{ route(auth()->user()?->can('nikah.view') ? 'admin.nikah.show' : 'matchmaker.nikah.show', $p) }}" class="text-xs font-semibold px-2.5 py-1 rounded-lg text-white shadow-sm hover:-translate-y-0.5 hover:opacity-90 transition" style="background: #0d6b6b">👁️ {{ __('db.Profile') }} #{{ $p->id }}</a>
        @endif
    @endif
</div>
