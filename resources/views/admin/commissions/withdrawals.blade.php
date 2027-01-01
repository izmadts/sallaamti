<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.commissions.ledger') }}" class="text-gray-400 hover:text-gray-600">Commission</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">💸 Withdrawal Requests</span>
        </div>
    </x-slot>

    {{-- Owner, 1 Jan 2027: counselors ask for their approved commission once it
         reaches Rs {{ $minimum }} (Admin > Settings). Send the money first, then
         mark it paid with the transaction ID. --}}
    @php
        $tabs = ['requested' => ['⏳ Waiting', '#d97706'], 'paid' => ['✅ Paid', '#059669'], 'rejected' => ['❌ Rejected', '#dc2626']];
        $methods = ['jazzcash' => 'JazzCash', 'easypaisa' => 'EasyPaisa', 'bank_transfer' => 'Bank transfer'];
    @endphp
    <div class="py-6">
        <div class="max-w-5xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">

            @if (session('status'))
            <div class="rounded-lg px-4 py-3 bg-green-50 text-green-800 text-sm font-semibold">✅ {{ session('status') }}</div>
            @endif
            @if ($errors->any())
            <div class="rounded-lg px-4 py-3 bg-red-50 text-red-700 text-sm">
                @foreach ($errors->all() as $e)<p>⚠️ {{ $e }}</p>@endforeach
            </div>
            @endif

            <div class="rounded-xl p-4 text-white shadow" style="background: linear-gradient(135deg, #047857, #059669);">
                <p class="font-bold">Counselors can ask once their approved commission reaches Rs {{ number_format($minimum) }}</p>
                <p class="text-sm opacity-90 mt-1">Change the minimum in Admin › Settings. Send the money first, then tap Paid and write the transaction ID.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                @foreach ($tabs as $key => [$label, $color])
                <a href="{{ route('admin.commissions.withdrawals', ['status' => $key]) }}"
                   class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:-translate-y-0.5 transition shadow"
                   style="background: {{ $status === $key ? $color : '#9ca3af' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
                @endforeach
            </div>

            @forelse ($withdrawals as $w)
            <div x-data="{ mode: null }" class="bg-white rounded-xl shadow p-4 border-l-4" style="border-color: {{ $tabs[$w->status][1] ?? '#9ca3af' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-bold text-gray-800">{{ $w->matchmaker?->name ?? 'Counselor #'.$w->matchmaker_id }}</p>
                        <p class="text-xs text-gray-500">{{ $w->matchmaker?->phone }} · asked {{ $w->created_at->timezone('Asia/Karachi')->format('d M Y, h:i A') }}</p>
                        <p class="text-2xl font-extrabold text-emerald-700 mt-1">Rs {{ number_format((float) $w->amount) }}</p>
                        <p class="text-xs text-gray-500">{{ count($w->entry_ids ?? []) }} approved {{ \Illuminate\Support\Str::plural('entry', count($w->entry_ids ?? [])) }}</p>
                    </div>
                    <div class="rounded-lg p-3 text-sm bg-gray-50 border border-gray-200" style="min-width:220px">
                        <p class="font-semibold text-gray-700">{{ $methods[$w->payout_method] ?? $w->payout_method }}</p>
                        @if ($w->payout_bank_name)<p class="text-gray-600">{{ $w->payout_bank_name }}</p>@endif
                        @if ($w->payout_account_title)<p class="text-gray-600">{{ $w->payout_account_title }}</p>@endif
                        <p class="font-mono text-gray-800">{{ $w->payout_account_number }}</p>
                    </div>
                </div>
                @if ($w->note)
                <p class="mt-2 text-sm text-gray-600 italic">“{{ $w->note }}”</p>
                @endif

                @if ($w->status === 'requested')
                @can('commissions.manage')
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" @click="mode = mode === 'paid' ? null : 'paid'" class="text-sm font-semibold px-4 py-2 rounded-lg text-white shadow hover:-translate-y-0.5 transition" style="background:#059669">✅ Paid</button>
                    <button type="button" @click="mode = mode === 'reject' ? null : 'reject'" class="text-sm font-semibold px-4 py-2 rounded-lg text-white shadow hover:-translate-y-0.5 transition" style="background:#dc2626">❌ Reject</button>
                </div>
                <form x-show="mode === 'paid'" x-cloak method="POST" action="{{ route('admin.commissions.withdrawals.paid', $w) }}" class="mt-3 flex flex-wrap gap-2">
                    @csrf
                    <input name="payment_reference" required maxlength="255" placeholder="Transaction ID / reference" class="flex-1 border-gray-300 rounded-lg text-sm" style="min-width:200px">
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white" style="background:#047857">Confirm paid</button>
                </form>
                <form x-show="mode === 'reject'" x-cloak method="POST" action="{{ route('admin.commissions.withdrawals.reject', $w) }}" class="mt-3 flex flex-wrap gap-2">
                    @csrf
                    <input name="reject_reason" required maxlength="500" placeholder="Why? (the counselor will see this)" class="flex-1 border-gray-300 rounded-lg text-sm" style="min-width:200px">
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white" style="background:#b91c1c">Confirm reject</button>
                </form>
                @endcan
                @else
                <p class="mt-3 text-sm {{ $w->status === 'paid' ? 'text-emerald-700' : 'text-red-700' }}">
                    {{ $w->status === 'paid' ? '✅ Paid · Ref: '.$w->payment_reference : '❌ Rejected: '.$w->reject_reason }}
                    · {{ $w->handledBy?->name ?? 'admin' }}, {{ $w->handled_at?->timezone('Asia/Karachi')->format('d M Y') }}
                </p>
                @endif
            </div>
            @empty
            <div class="bg-white rounded-xl shadow p-8 text-center text-gray-500">No requests here.</div>
            @endforelse

            @if ($withdrawals instanceof \Illuminate\Contracts\Pagination\Paginator)
            <div>{{ $withdrawals->links() }}</div>
            @endif
        </div>
    </div>
</x-admin-layout>
