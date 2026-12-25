@props(['lead'])
{{-- Owner, 25 Dec 2026: from the lead list straight to the client's Nikah
     profile (view) and its admin edit page (manage), once the account and
     profile exist. Taps here never open the lead row underneath. --}}
@php
    $profile = $lead->nikahProfile;
    $viewer = auth()->user();
@endphp
@if ($profile && $viewer)
<div {{ $attributes->merge(['class' => 'flex flex-wrap gap-1.5']) }} onclick="event.stopPropagation()">
    @can('nikah.view')
    <a href="{{ route('admin.nikah.show', $profile) }}"
        class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1.5 rounded-lg text-white shadow-sm hover:-translate-y-0.5 transition"
        style="background:#0d6b6b">👁️ Profile</a>
    @endcan
    @can('nikah.manage')
    <a href="{{ route('admin.nikah.edit', $profile) }}"
        class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1.5 rounded-lg text-white shadow-sm hover:-translate-y-0.5 transition"
        style="background:#b8962e">✏️ Manage profile</a>
    @endcan
</div>
@endif
