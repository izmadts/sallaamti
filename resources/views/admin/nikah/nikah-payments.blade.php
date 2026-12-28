<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pending Payment Confirmations</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-4">

            <form id="bulkConfirmForm" method="POST" action="{{ route('admin.nikah.payments.bulk-confirm') }}">@csrf</form>

            @if ($profiles->isNotEmpty())
            <div class="bg-white p-3 rounded-lg shadow-sm flex items-center justify-between">
                <p class="text-xs text-gray-500">Tick several receipts, then confirm their payments together (payment only: the profiles still wait in Nikah Verification).</p>
                <button type="submit" form="bulkConfirmForm" onclick="return confirm('Confirm the payments of all ticked receipts?')"
                    class="bg-teal-600 text-white text-sm px-4 py-2 rounded-lg shadow-sm hover:bg-teal-700 hover:-translate-y-0.5 transition">💳 Payment only, for ticked</button>
            </div>
            @endif

            @forelse ($profiles as $profile)
            <div class="bg-white shadow-sm rounded-lg p-6">
                <div class="flex flex-wrap justify-between items-start gap-3">
                    <div class="flex gap-3">
                        <input type="checkbox" name="profile_ids[]" value="{{ $profile->id }}" form="bulkConfirmForm" class="mt-1 rounded" title="Select for bulk confirmation">
                        <div>
                            <h3 class="font-semibold">{{ $profile->user?->name ?? 'Deleted account' }} ({{ $profile->user?->email ?? '—' }})</h3>
                            <p class="text-sm text-gray-500">Amount: Rs. {{ number_format($profile->payment_amount) }} via {{ ucfirst(str_replace('_', ' ', $profile->payment_method)) }}</p>
                            @if ($profile->payment_reference)
                            <p class="text-sm text-gray-500">Reference: {{ $profile->payment_reference }}</p>
                            @endif
                            {{-- Anti-fraud (owner, 20 Dec 2026): who uploaded it, and the same receipt elsewhere. --}}
                            @if ($profile->paymentSubmittedBy)
                            <p class="text-sm mt-1"><span class="font-semibold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800">📱 Uploaded by {{ $profile->paymentSubmittedBy->name }}{{ \App\Support\CustomerService::isCsr($profile->paymentSubmittedBy) ? ' (Customer Service)' : '' }}</span>
                                <span class="text-xs text-gray-400">{{ $profile->payment_submitted_at?->timezone('Asia/Karachi')->format('d M, g:i a') }} · earns the commission once you confirm</span></p>
                            @else
                            <p class="text-xs text-gray-400 mt-1">Uploaded by the member{{ $profile->payment_submitted_at ? ' · '.$profile->payment_submitted_at->timezone('Asia/Karachi')->format('d M, g:i a') : '' }}</p>
                            @endif
                            {{-- Customer service's check (29 Dec 2026). --}}
                            @if ($profile->csr_check === 'ok')
                            <p class="text-sm mt-1"><span class="font-semibold px-2 py-0.5 rounded-full bg-green-600 text-white">✓ CR checked: all good</span> <span class="text-xs text-gray-500">{{ $profile->csrCheckedBy?->name }} · {{ $profile->csr_checked_at?->timezone('Asia/Karachi')->format('d M, g:i a') }}{{ $profile->csr_check_note ? ' · “'.$profile->csr_check_note.'”' : '' }}</span></p>
                            @elseif ($profile->csr_check === 'problem')
                            <p class="text-sm mt-1"><span class="font-semibold px-2 py-0.5 rounded-full bg-red-600 text-white">⚠️ CR found a problem</span> <span class="text-sm text-red-700">“{{ $profile->csr_check_note }}”</span> <span class="text-xs text-gray-500">{{ $profile->csrCheckedBy?->name }}</span></p>
                            @else
                            <p class="text-xs text-gray-400 mt-1">Not checked by customer service yet.</p>
                            @endif
                            @php $dupes = $profile->duplicatePaymentProfiles(); @endphp
                            @if ($dupes->isNotEmpty())
                            <div class="mt-2 p-2 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700">
                                ⚠️ Same receipt or transaction ID already used on profile
                                @foreach ($dupes as $d)<strong>#{{ $d->id }}</strong> ({{ $d->payment_status }})@if (! $loop->last), @endif @endforeach.
                                Check the account statement before confirming. Bulk confirm skips this one.
                            </div>
                            @endif
                        </div>
                    </div>
                    <span class="text-xs bg-yellow-100 text-yellow-800 px-2 py-1 rounded-full">Submitted</span>
                </div>

                @if ($profile->payment_screenshot)
                <div class="mt-3">
                    <a href="{{ route('nikah.file', [$profile, 'payment_screenshot']) }}" target="_blank">
                        <img src="{{ route('nikah.file', [$profile, 'payment_screenshot']) }}" class="w-48 rounded border hover:opacity-80">
                    </a>
                </div>
                @endif

                {{-- Owner, 29 Dec 2026: one main action, each button says what it does.
                     Confirm + Verify = the usual final step (money right, profile live).
                     Payment only = money right, but the profile still needs a look
                     (it waits in Nikah Verification). Reject = wrong / fake receipt. --}}
                <div class="mt-4 flex flex-wrap items-start gap-3">
                    <form method="POST" action="{{ route('admin.nikah.payments.confirm-verify', $profile) }}">
                        @csrf
                        <button class="bg-emerald-700 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm hover:bg-emerald-800 hover:-translate-y-0.5 transition">✅ Confirm + Verify</button>
                        <p class="text-[11px] text-gray-500 mt-1 max-w-[14rem]">Money is right and the profile goes live. The usual step.</p>
                    </form>
                    <form method="POST" action="{{ route('admin.nikah.payments.confirm', $profile) }}">
                        @csrf
                        <button class="bg-teal-600 text-white text-sm px-4 py-2 rounded-lg shadow-sm hover:bg-teal-700 hover:-translate-y-0.5 transition">💳 Payment only</button>
                        <p class="text-[11px] text-gray-500 mt-1 max-w-[14rem]">Money is right, but check the profile first: it waits in Nikah Verification.</p>
                    </form>
                    <form method="POST" action="{{ route('admin.nikah.payments.reject', $profile) }}">
                        @csrf
                        <div class="flex gap-2">
                            <input type="text" name="payment_rejection_reason" placeholder="Why rejected?" class="border-gray-300 rounded-lg text-sm px-2" required>
                            <button class="bg-red-600 text-white text-sm px-4 py-2 rounded-lg shadow-sm hover:bg-red-700 hover:-translate-y-0.5 transition">✖ Reject</button>
                        </div>
                        <p class="text-[11px] text-gray-500 mt-1">Wrong or fake receipt. The uploader is told the reason.</p>
                    </form>
                </div>
            </div>
            @empty
            <p class="text-gray-500">No pending payment confirmations.</p>
            @endforelse

            {{ $profiles->links() }}
        </div>
    </div>
</x-admin-layout>