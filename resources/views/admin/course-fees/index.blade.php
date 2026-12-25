<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">💳 Certificate Fees (Digital Skills)</h2>
    </x-slot>
    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            @if (session('status'))
            <div class="rounded-lg p-3 text-sm font-semibold bg-emerald-50 text-emerald-800">✅ {{ session('status') }}</div>
            @endif

            <div class="bg-white rounded-xl shadow-sm p-4 flex flex-wrap justify-between items-center gap-3">
                <p class="text-sm text-gray-600">Confirmed so far: <span class="font-bold text-emerald-700">Rs {{ number_format($totalConfirmed) }}</span></p>
                <form method="GET">
                    <select name="status" class="border-gray-300 rounded text-sm" onchange="this.form.submit()">
                        @foreach (['submitted' => 'Waiting for review', 'confirmed' => 'Confirmed', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label)
                        <option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </form>
            </div>

            <div class="space-y-3">
                @forelse ($payments as $p)
                <div class="bg-white rounded-xl shadow-sm p-4">
                    <div class="flex flex-wrap justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ $p->user?->name ?? "(deleted account)" }} <span class="text-xs text-gray-400">{{ $p->user?->email }}</span></p>
                            <p class="text-sm text-gray-600">{{ $p->course?->title ?? "(deleted course)" }}</p>
                            <p class="text-sm text-gray-600">Rs {{ number_format($p->amount) }} · {{ ucfirst(str_replace('_', ' ', $p->payment_method)) }} @if ($p->payment_reference) · Ref {{ $p->payment_reference }} @endif</p>
                            <p class="text-xs text-gray-400 mt-1">{{ $p->created_at->format('d M Y, h:i A') }}
                                @if ($p->reviewed_at) · {{ ucfirst($p->status) }} by {{ $p->reviewer?->name }} {{ $p->reviewed_at->format('d M Y') }} @endif</p>
                            @if ($p->rejection_reason)<p class="text-xs text-red-600 mt-1">{{ $p->rejection_reason }}</p>@endif
                            @if ($p->payment_screenshot)
                            <a href="{{ route('admin.course-fees.screenshot', $p) }}" target="_blank" class="text-xs text-blue-600 underline">View screenshot</a>
                            @endif
                        </div>
                        <span class="self-start text-xs font-bold px-2.5 py-1 rounded-full
                            {{ $p->status === 'confirmed' ? 'bg-emerald-100 text-emerald-800' : ($p->status === 'rejected' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800') }}">{{ ucfirst($p->status) }}</span>
                    </div>
                    @if ($p->status === 'submitted')
                    <div class="flex flex-wrap gap-2 mt-3">
                        <form method="POST" action="{{ route('admin.course-fees.confirm', $p) }}">
                            @csrf
                            <button class="bg-emerald-600 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow hover:-translate-y-0.5 transition">✓ Confirm</button>
                        </form>
                        <form method="POST" action="{{ route('admin.course-fees.reject', $p) }}" class="flex gap-2 flex-1 min-w-[240px]">
                            @csrf
                            <input name="rejection_reason" required maxlength="255" placeholder="Reason (shown to the student)" class="border-gray-300 rounded-lg text-sm flex-1">
                            <button class="bg-red-600 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow hover:-translate-y-0.5 transition">Reject</button>
                        </form>
                    </div>
                    @endif
                </div>
                @empty
                <div class="bg-white rounded-xl shadow-sm p-10 text-center text-gray-500">Nothing here.</div>
                @endforelse
            </div>
            {{ $payments->links() }}
        </div>
    </div>
</x-admin-layout>
