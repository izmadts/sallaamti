@props(['lead', 'open' => false])

{{-- Owner, 24 Dec 2026: the one-step "I called them" form, so a counselor
     can move a lead on (new status + next call date + note) right from the
     dashboard or the client list, instead of opening its page. Saving with a
     date after today takes it off "Calls Due Today"; Closed takes it off for
     good. Posts to
     Matchmaker\ClientController::quickUpdate(); errors use their own bag per
     lead so they show under this row. --}}
@php
    $bag = $errors->getBag('quick_' . $lead->id);
    $hasErrors = $bag->any();
    $statusOptions = collect(\App\Models\Lead::statusOptions(true))
        ->reject(fn ($label, $key) => $key === 'verified' && $lead->status !== 'verified');
    $closingStatuses = \App\Models\Lead::NO_FOLLOW_UP_STATUSES;
    $isOld = $hasErrors && (int) old('quick_lead_id') === (int) $lead->id;
    $selected = $isOld ? old('status') : ($lead->status === 'new' ? 'reached' : $lead->status);
    // Owner, 25 Dec 2026: a counselor's close needs a reason + the admin's OK,
    // a next-call date at most 30 days ahead, and at most 3 follow-ups.
    $needsApproval = !\App\Support\LeadGuard::trusted($lead);
    $followUps = (int) $lead->follow_up_count;
    $maxFollowUps = \App\Support\LeadGuard::MAX_FOLLOW_UPS;
@endphp
<x-lead-close-status :lead="$lead" />
<div x-data="{ open: @js($open || $hasErrors), status: @js($selected), current: @js($lead->status), closing: @js($closingStatuses), approvalFor: @js(\App\Support\LeadGuard::CLOSING_STATUSES), needsApproval: @js($needsApproval) }" class="mt-2">
    <button type="button" @click="open = !open"
        class="inline-flex items-center gap-1 text-xs font-semibold px-3 py-1.5 rounded-lg text-white shadow-sm hover:-translate-y-0.5 hover:opacity-90 transition"
        style="background: var(--mm-plum, #7c2d5a);">
        ✅ {{ __('db.Call done? Update') }}
    </button>

    <form x-show="open" x-cloak method="POST" action="{{ route('matchmaker.clients.quick-update', $lead) }}"
        class="mt-2 p-3 rounded-lg border border-gray-200 bg-gray-50 space-y-2">
        @csrf
        <input type="hidden" name="quick_lead_id" value="{{ $lead->id }}">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <label class="block">
                <span class="text-[11px] font-semibold text-gray-500">{{ __('db.What happened?') }}</span>
                <select name="status" x-model="status" class="mt-0.5 w-full border-gray-300 rounded-md text-sm">
                    @foreach ($statusOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block" x-show="!closing.includes(status)">
                <span class="text-[11px] font-semibold text-gray-500">📅 {{ __('db.Next call on') }}</span>
                <input type="date" name="next_follow_up_at" min="{{ now()->addDay()->toDateString() }}" max="{{ now()->addDays(\App\Support\LeadGuard::MAX_FOLLOW_UP_DAYS)->toDateString() }}"
                    value="{{ $isOld ? old('next_follow_up_at') : now()->addDays(2)->toDateString() }}"
                    :disabled="closing.includes(status)"
                    class="mt-0.5 w-full border-gray-300 rounded-md text-sm">
                @unless (in_array($lead->status, \App\Support\LeadGuard::PROGRESS_STATUSES, true))
                <span class="block text-[11px] mt-0.5 {{ $followUps >= $maxFollowUps ? 'text-red-700 font-semibold' : 'text-gray-500' }}">{{ __('db.Follow-ups used: :n of :max', ['n' => $followUps, 'max' => $maxFollowUps]) }}</span>
                @endunless
            </label>
        </div>
        <div x-show="needsApproval && approvalFor.includes(status) && status !== current" x-cloak class="rounded-md p-2 bg-amber-50 text-amber-800 text-xs space-y-1">
            <p class="font-semibold">🔒 {{ __('db.Closing needs the admin\'s approval. Write why (at least 10 letters); the admin may call the client to check.') }}</p>
            <x-close-reason-picks />
            <textarea x-ref="reason" name="close_reason" rows="2" maxlength="1000" :disabled="!(needsApproval && approvalFor.includes(status) && status !== current)"
                class="w-full border-gray-300 rounded-md text-sm text-gray-800" placeholder="{{ __('db.Why should this lead be closed?') }}">{{ $isOld ? old('close_reason') : '' }}</textarea>
        </div>
        <input type="text" name="call_note" maxlength="500" value="{{ $isOld ? old('call_note') : '' }}"
            placeholder="{{ __('db.Short note (optional): what did they say?') }}"
            class="w-full border-gray-300 rounded-md text-sm">
        @if ($hasErrors)
        <div class="text-xs text-red-600 space-y-0.5">
            @foreach ($bag->all() as $message)
            <p>⚠️ {{ $message }}</p>
            @endforeach
        </div>
        @endif
        <div class="flex justify-end gap-2">
            <button type="button" @click="open = false" class="text-xs text-gray-500 px-3 py-1.5 hover:underline">{{ __('db.Cancel') }}</button>
            <button class="text-xs font-semibold px-4 py-1.5 rounded-lg text-white shadow-sm hover:opacity-90" style="background: #16a34a;">💾 {{ __('db.Save') }}</button>
        </div>
    </form>
</div>
