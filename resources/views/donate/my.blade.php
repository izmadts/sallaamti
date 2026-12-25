{{-- My donations (donation transparency): each donation, its fund, and
     where it was used with the receipt. --}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">{{ __('db.My Donations') }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <p class="text-sm text-gray-500">{{ __('db.Your donations are used in the order they arrive. Here you can see where each one went, with the receipt.') }}
                <a href="{{ route('transparency') }}" class="text-teal-700 underline">{{ __("db.See every fund's account") }}</a></p>

            @forelse ($donations as $donation)
            @php($u = \App\Services\DonationTransparency::usesOf($donation))
            <div class="bg-white rounded-lg shadow-sm p-4">
                <div class="flex justify-between items-start gap-3">
                    <div>
                        <p class="font-medium">Rs. {{ number_format($donation->amount) }} · {{ $donation->fund?->name() ?? $donation->purpose }}</p>
                        <p class="text-xs text-gray-400">{{ $donation->donation_number }} | {{ $donation->created_at->translatedFormat('d M Y') }}</p>
                    </div>
                    <span class="text-xs px-2 py-1 rounded-full {{ $donation->payment_status === 'confirmed' ? 'bg-green-100 text-green-800' : ($donation->payment_status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800') }}">
                        {{ __('db.' . ucfirst($donation->payment_status)) }}
                    </span>
                </div>
                @if ($donation->payment_status === 'confirmed')
                    <div class="mt-3">
                        <div class="flex justify-between text-xs text-gray-500 mb-1">
                            <span>{{ __('db.Used') }}: {{ $u['percent'] }}%</span>
                            <span>Rs {{ number_format($u['used']) }} / {{ number_format($donation->amount) }}</span>
                        </div>
                        <div class="h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-2 bg-teal-600" style="width: {{ $u['percent'] }}%"></div></div>
                        @if ($u['items'])
                        <ul class="mt-3 space-y-1.5">
                            @foreach ($u['items'] as $i)
                            <li class="text-sm text-gray-700 flex justify-between gap-3">
                                <span>{{ \Illuminate\Support\Carbon::parse($i['date'])->translatedFormat('d M Y') }} · {{ $i['title'] }}</span>
                                <span class="whitespace-nowrap">Rs {{ number_format($i['amount']) }}
                                    @if ($i['receipt_url']) · <a href="{{ $i['receipt_url'] }}" target="_blank" class="text-teal-700 underline">{{ __('db.Receipt') }}</a>@endif</span>
                            </li>
                            @endforeach
                        </ul>
                        @else
                        <p class="text-xs text-gray-500 mt-2">{{ __('db.Not used yet. You will get a notification when it is.') }}</p>
                        @endif
                    </div>
                @endif
            </div>
            @empty
            <p class="text-gray-500">{{ __("db.You haven't made any donations yet.") }} <a href="{{ route('donate.create') }}" class="text-pink-600 underline">{{ __('db.Donate now') }}</a></p>
            @endforelse
        </div>
    </div>
</x-app-layout>
