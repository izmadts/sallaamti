<x-admin-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">🔁 {{ __('db.Duplicate leads') }}</h2>
            <a href="{{ route('admin.leads.index') }}" class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90 hover:-translate-y-0.5 transition" style="background:#0d6b6b">← {{ __('db.Leads') }}</a>
        </div>
    </x-slot>

    {{-- Owner, 29 Dec 2026: one lead per person. These are the leads made
         before that rule that share a number or email. Pick the one to keep,
         Merge: everything moves to it and the others are closed as duplicates. --}}
    <div class="py-6">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @if (session('status'))
            <div class="p-4 bg-green-50 border border-green-200 text-green-800 rounded-lg text-sm">✅ {{ session('status') }}</div>
            @endif
            @if (session('warning'))
            <div class="p-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-lg text-sm">💳 {{ session('warning') }}</div>
            @endif
            @if (session('error'))
            <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">⚠️ {{ session('error') }}</div>
            @endif
            @if ($errors->any())
            <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
            @endif

            <div class="rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm text-gray-700">
                <p class="font-semibold text-teal-900">{{ __('db.How merging works') }}</p>
                <p class="mt-1">{{ __('db.Each box is one person: their leads share a phone number or email. The lead marked "Keep" is the one furthest along (profile, then status). Change it if you want, then Merge. Its timeline, notes, requirements, shortlist, proposals, messages and requests move to the kept lead; the others are closed as "Duplicate of #X" and their number / email is cleared. Nothing is deleted.') }}</p>
                <p class="mt-2">{{ __('db.Two Nikah profiles: the verified one stays as it is (if neither is verified, the one whose fee is further along, else the Keep lead\'s). Only its empty fields are filled from the other, new text (about, expectations, other preferences) is added under its own, and the other\'s photos, interests, shortlists and proposals move to it. The other profile is switched off as "Duplicate of #X". Two verified profiles are never merged.') }}</p>
            </div>

            <p class="text-sm font-bold text-gray-700">{{ __('db.:n people with more than one lead', ['n' => $groups->count()]) }}</p>

            @forelse ($groups as $gi => $group)
            <form method="POST" action="{{ route('admin.leads.duplicates.merge') }}" class="bg-white rounded-xl shadow-sm p-4 space-y-2"
                onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('db.Merge these leads into the one marked Keep? The others will be closed as duplicates.')) }})">
                @csrf
                @foreach ($group as $lead)
                <input type="hidden" name="lead_ids[]" value="{{ $lead->id }}">
                <label class="flex flex-wrap items-start gap-3 p-3 rounded-lg border cursor-pointer hover:bg-gray-50 has-[:checked]:border-teal-500 has-[:checked]:bg-teal-50">
                    <input type="radio" name="keep_id" value="{{ $lead->id }}" class="mt-1" {{ $suggested[$gi] === $lead->id ? 'checked' : '' }}>
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.leads.show', $lead) }}" target="_blank" class="font-semibold text-gray-900 hover:underline">#{{ $lead->id }} · {{ $lead->name }}</a>
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status) }}</span>
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::interestStyle($lead->interest) }}">{{ \App\Models\Lead::interestLabel($lead->interest) }}</span>
                            @if ($lead->nikah_profile_id)<span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-pink-100 text-pink-700">💍 #{{ $lead->nikah_profile_id }} {{ $lead->nikahProfile?->verification_status }}</span>@endif
                            @if ($suggested[$gi] === $lead->id)<span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-teal-600 text-white">{{ __('db.Suggested keep') }}</span>@endif
                        </div>
                        <p class="text-xs text-gray-600 mt-1">
                            📞 {{ $lead->phone ?: '—' }} · ✉️ {{ $lead->email ?: '—' }} · 🧑‍💼 {{ $lead->assignedTo?->name ?? __('db.Unassigned') }} · 🕒 {{ $lead->created_at?->format('d M Y') }}
                        </p>
                    </div>
                </label>
                @endforeach
                <div class="flex justify-end">
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background:#be185d">🔗 {{ __('db.Merge into Keep') }}</button>
                </div>
            </form>
            @empty
            <div class="bg-white rounded-xl shadow-sm p-8 text-center text-gray-500">✅ {{ __('db.No duplicate leads. Every number and email is on one lead.') }}</div>
            @endforelse
        </div>
    </div>
</x-admin-layout>
