@props(['lead'])
{{-- Owner, 29 Dec 2026: a counselor / customer service sees the same facts
     about a lead as the admin's lead list: the profile's state and fee, who
     it is for, city, source, when / where / by whom it was made, follow-ups
     used, how far matchmaking got and the last note. Information only: the
     admin-only actions stay on the admin pages. --}}
@php
    $facts = $lead->cardFacts();
    $p = $lead->nikahProfile;
    $place = collect([$lead->city ? \Illuminate\Support\Str::limit($lead->city, 24) : null, $facts['who'], $lead->source ? ucfirst($lead->source) : null])->filter()->implode(' · ');
    $followUps = (int) $lead->follow_up_count;
    $max = \App\Support\LeadGuard::MAX_FOLLOW_UPS;
    // The list query adds these as columns; a single lead page has the relations.
    $batches = $lead->relationLoaded('proposalBatches') ? $lead->proposalBatches : collect();
    $shortCount = (int) ($lead->shortlist_items_count ?? ($lead->relationLoaded('shortlistItems') ? $lead->shortlistItems->count() : 0));
    $matched = $lead->has_matched_proposal ?? $batches->contains(fn ($b) => $b->relationLoaded('proposals') && $b->proposals->contains('response', 'interested'));
    $sent = $lead->has_sent_batch ?? $batches->contains('status', 'sent');
    $hasReq = $lead->requirement_exists ?? ($lead->relationLoaded('requirement') && $lead->requirement);
@endphp
<div {{ $attributes->merge(['class' => 'space-y-1']) }}>
    <div class="flex flex-wrap gap-1">
        @if ($lead->nikah_profile_id && $p)
            @php $v = ['verified' => [__('db.Profile verified'), '#059669', '#ffffff'], 'rejected' => [__('db.Profile rejected'), '#fee2e2', '#b91c1c']][$p->verification_status] ?? [__('db.Profile pending'), '#fef3c7', '#92400e']; @endphp
            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="background:{{ $v[1] }};color:{{ $v[2] }}">#{{ $p->id }} · {{ $v[0] }}</span>
            @if ($p->verification_status !== 'verified' && in_array($p->payment_status, ['unpaid', 'rejected'], true) && (float) $p->applicableVerificationFee() > 0)
            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="background:#ffedd5;color:#9a3412">💵 {{ __('db.Fee due') }}</span>
            @elseif ($p->payment_status === 'submitted')
            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="background:#e0e7ff;color:#3730a3">💵 {{ __('db.Fee sent, admin checking') }}</span>
            @endif
        @elseif ($lead->nikah_profile_id)
            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-500">{{ __('db.Profile deleted') }}</span>
        @else
            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">{{ __('db.No profile yet') }}</span>
        @endif
        @if ($facts['gender'])<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $facts['gender'] === 'Aurat' ? 'bg-pink-50 text-pink-700' : 'bg-sky-50 text-sky-700' }}">{{ $facts['gender'] }}</span>@endif
        @if ($facts['fee'] === 'today')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-600 text-white">💵 Aaj fee</span>
        @elseif ($facts['fee'] === 'week')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-800">💵 Is hafte fee</span>@endif
        @if ($lead->package_payment_status === 'submitted')<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-purple-100 text-purple-700">💳 {{ __('db.Package payment sent') }}</span>@endif
        @if ($matched)
        <span class="text-[11px] px-2 py-0.5 rounded-full bg-pink-100 text-pink-700 font-semibold">💍 {{ __('db.Matched') }}</span>
        @elseif ($sent)
        <span class="text-[11px] px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-semibold">📤 {{ __('db.Proposal Sent') }}</span>
        @elseif ($shortCount > 0)
        <span class="text-[11px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 font-semibold">📝 {{ __('db.Shortlisted') }} ({{ $shortCount }})</span>
        @elseif ($hasReq)
        <span class="text-[11px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 font-semibold">📋 {{ __('db.Requirements Set') }}</span>
        @endif
    </div>
    @if ($place)<p class="text-xs text-gray-600">📍 {{ $place }}</p>@endif
    <p class="text-xs text-gray-500 flex flex-wrap gap-x-3">
        <span title="{{ __('db.When the lead was made') }}">🕒 {{ $lead->created_at?->timezone('Asia/Karachi')->format('d M Y, g:i a') }}</span>
        @if (\App\Models\Lead::originLabel($lead->origin))<span>🧭 {{ \App\Models\Lead::originLabel($lead->origin) }}</span>@endif
        @if ($lead->createdBy)<span>✍️ {{ \Illuminate\Support\Str::limit($lead->createdBy->name, 20) }}</span>@endif
        @if ($lead->assigned_at)<span title="{{ __('db.Given to the counselor on') }}">📥 {{ $lead->assigned_at->timezone('Asia/Karachi')->format('d M') }}</span>@endif
        @unless (in_array($lead->status, \App\Support\LeadGuard::PROGRESS_STATUSES, true))
        <span class="{{ $followUps >= $max ? 'text-red-600 font-semibold' : '' }}">🔁 {{ __('db.Follow-ups') }} {{ $followUps }}/{{ $max }}</span>
        @endunless
    </p>
    @if ($facts['last_note'])<p class="text-xs text-gray-500 italic truncate" title="{{ $facts['last_note'] }}">📝 {{ \Illuminate\Support\Str::limit($facts['last_note'], 90) }}</p>@endif
</div>
