<x-matchmaker-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">🛡️ {{ __('db.Verify queue') }}</h2>
    </x-slot>

    <div class="py-6 max-w-5xl mx-auto px-3 sm:px-6 space-y-4">
        @if (session('status'))
            <p class="bg-green-50 text-green-800 rounded-lg p-3 text-sm">{{ session('status') }}</p>
        @endif

        <p class="text-sm text-gray-600">{{ __('db.Clients whose fee receipt is in. Green = payment confirmed by admin, ready for you to verify. Yellow = waiting for admin to confirm the payment.') }}</p>

        @forelse ($profiles as $profile)
            @php $lead = $leads[$profile->id] ?? null; $ready = $profile->payment_status === 'confirmed'; @endphp
            <div class="bg-white rounded-xl shadow-sm p-4 flex flex-wrap items-center justify-between gap-3 border-l-4 {{ $ready ? 'border-green-500' : 'border-yellow-400' }}">
                <div class="min-w-0">
                    <p class="font-semibold text-gray-800">#{{ $profile->id }} · {{ $profile->user?->name ?? '—' }}
                        <span class="text-xs font-normal text-gray-500">{{ $profile->age ? $profile->age . ' ' . __('db.yrs') : '' }} · {{ $profile->city }} · {{ ucfirst((string) $profile->user?->gender) }}</span>
                    </p>
                    <p class="text-xs mt-1">
                        <span class="px-2 py-0.5 rounded-full {{ $ready ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">
                            {{ $ready ? __('db.Payment confirmed: verify now') : __('db.Receipt sent: admin to confirm') }}
                        </span>
                        @if ($lead)
                            <span class="text-gray-500 ml-2">{{ __('db.Counselor') }}: {{ $lead->assignedTo?->name ?? __('db.Unassigned') }}</span>
                        @endif
                        @if ($profile->payment_submitted_at)
                            <span class="text-gray-400 ml-2">{{ $profile->payment_submitted_at->diffForHumans() }}</span>
                        @endif
                    </p>
                </div>
                <div class="flex gap-2">
                    @if ($ready)
                        <form method="POST" action="{{ route('matchmaker.csr.approve', $profile) }}">
                            @csrf
                            <button class="text-white text-sm font-semibold px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 hover:-translate-y-0.5 transition">✅ {{ __('db.Verify') }}</button>
                        </form>
                    @endif
                    <a href="{{ route('matchmaker.nikah.show', $profile) }}" class="text-sm font-semibold px-4 py-2 rounded-lg bg-teal-600 text-white hover:bg-teal-700">{{ __('db.Open') }} →</a>
                </div>
            </div>
        @empty
            <p class="bg-white rounded-xl shadow-sm p-6 text-center text-gray-500">✅ {{ __('db.Nothing waiting. Every client with a receipt is verified.') }}</p>
        @endforelse

        {{ $profiles->links() }}
    </div>
</x-matchmaker-layout>
