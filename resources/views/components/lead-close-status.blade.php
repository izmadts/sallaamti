@props(['lead', 'full' => false])

{{-- Owner, 25 Dec 2026: a counselor's close request waits for the admin.
     Shows it on the lead's card / page: pending, approved or rejected (with
     the admin's note) for 14 days after the decision. --}}
@php
    $closeRequest = $lead->visibleCloseRequest();
@endphp
@if ($closeRequest)
    @if ($closeRequest->state === 'pending')
    <div class="rounded-lg px-3 py-2 mt-2 text-xs bg-amber-50 text-amber-800">
        ⏳ <span class="font-semibold">{{ __('db.Close request waiting for the admin') }}</span>
        ({{ \App\Models\Lead::statusOptions(true)[$closeRequest->to_status] ?? $closeRequest->to_status }})
        @if ($full) <span class="block mt-0.5 text-amber-700">“{{ $closeRequest->reason }}”</span> @endif
    </div>
    @elseif ($closeRequest->state === 'rejected')
    <div class="rounded-lg px-3 py-2 mt-2 text-xs bg-red-50 text-red-700">
        ❌ <span class="font-semibold">{{ __('db.Admin did not approve the close: keep working on this lead.') }}</span>
        @if ($closeRequest->review_note) <span class="block mt-0.5">“{{ $closeRequest->review_note }}”</span> @endif
    </div>
    @elseif ($closeRequest->state === 'approved' && $full)
    <div class="rounded-lg px-3 py-2 mt-2 text-xs bg-gray-100 text-gray-700">
        ✅ {{ __('db.Admin approved the close.') }}
        @if ($closeRequest->review_note) <span class="block mt-0.5">“{{ $closeRequest->review_note }}”</span> @endif
    </div>
    @endif
@endif
