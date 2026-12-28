{{-- Owner, 29 Dec 2026: one lead per person. When a number / email is
     already on a lead, the lead that has it, with a link to open it
     (App\Support\LeadDuplicates::reference()). --}}
@if (session('duplicate_lead'))
@php $d = session('duplicate_lead'); @endphp
<div {{ $attributes->merge(['class' => 'mb-4 p-4 rounded-xl border-2 border-amber-400 bg-amber-50 text-sm shadow-sm']) }}>
    <p class="font-bold text-amber-900">🔁 {{ __('db.This client is already in the system') }}</p>
    <div class="mt-2 bg-white rounded-lg p-3 border border-amber-200">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-semibold text-gray-900">#{{ $d['id'] }} · {{ $d['name'] }}</span>
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full" style="{{ $d['status_style'] }}">{{ $d['status_label'] }}</span>
            <span class="text-xs text-gray-500">{{ __('db.' . $d['interest_label']) }}</span>
        </div>
        <p class="mt-1 text-xs text-gray-600">
            @if ($d['phone'])📞 {{ $d['phone'] }} @endif
            @if ($d['email']) · ✉️ {{ $d['email'] }}@endif
            · 🧑‍💼 {{ $d['counselor'] ?? __('db.Unassigned') }}
            @if ($d['created_at']) · 🕒 {{ $d['created_at'] }}@endif
        </p>
    </div>
    @if ($d['url'])
    <a href="{{ $d['url'] }}" class="inline-block mt-3 text-white text-sm font-semibold px-4 py-2 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background:#0d6b6b">👉 {{ __('db.Open this lead') }} #{{ $d['id'] }}</a>
    @else
    <p class="mt-2 text-xs text-amber-800">{{ __('db.This lead is with another counselor. Ask the admin to move it to you instead of adding it again.') }}</p>
    @endif
</div>
@endif
