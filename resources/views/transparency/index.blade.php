{{-- Public transparency page (donation transparency, owner decision 11):
     each fund's money in, spent and left, and every expense with its
     receipt, month by month. Never a donor's name or amount, never the
     people helped. --}}
<x-guest-layout :title="__('db.Where your donations go') . ' · Sallaamti'" :description="__('db.Every fund, every expense, with receipts.')">
<div dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}" class="py-10 bg-cream">
<div class="max-w-5xl mx-auto px-4 space-y-8">
    <div class="text-center">
        <h1 class="text-3xl md:text-4xl font-extrabold text-gray-900">{{ __('db.Where your donations go') }}</h1>
        <p class="text-gray-600 mt-2 max-w-2xl mx-auto">{{ __('db.Every rupee given to Sallaamti goes into the fund the donor chose. Here is what came into each fund, what was spent and on what, with the receipts. Donors and the people helped are never named.') }}</p>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach ($totals as $t)
        @php($pct = $t['received'] > 0 ? min(100, (int) round(100 * $t['spent'] / $t['received'])) : 0)
        <div class="bg-white rounded-2xl shadow-sm p-5">
            <p class="text-lg font-bold text-gray-900">{{ $t['fund']->name() }}</p>
            @if ($t['fund']->description())<p class="text-xs text-gray-500 mt-1">{{ $t['fund']->description() }}</p>@endif
            <div class="mt-3 space-y-1 text-sm">
                <p class="flex justify-between"><span class="text-gray-500">{{ __('db.Received') }}</span><b>Rs {{ number_format($t['received']) }}</b></p>
                <p class="flex justify-between"><span class="text-gray-500">{{ __('db.Spent') }}</span><b>Rs {{ number_format($t['spent']) }}</b></p>
                <p class="flex justify-between"><span class="text-gray-500">{{ __('db.Left') }}</span><b class="text-teal-700">Rs {{ number_format(max(0, $t['left'])) }}</b></p>
            </div>
            <div class="h-2 rounded-full bg-gray-100 mt-3 overflow-hidden"><div class="h-2 bg-teal-600" style="width: {{ $pct }}%"></div></div>
            <p class="text-xs text-gray-400 mt-1">{{ $pct }}% {{ __('db.used') }} · {{ $t['donations'] }} {{ __('db.donations') }}</p>
        </div>
        @endforeach
    </div>

    <div class="text-center">
        <a href="{{ route('donate.create') }}" class="inline-block text-white font-bold px-6 py-3 rounded-xl" style="background:#0d6b6b">{{ __('db.Donate now') }}</a>
    </div>

    <div class="space-y-6">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('db.Monthly report') }}</h2>
        @forelse ($months as $month => $items)
        <div class="bg-white rounded-2xl shadow-sm p-5">
            <div class="flex justify-between items-center mb-3">
                <h3 class="font-bold text-gray-800">{{ \Illuminate\Support\Carbon::parse($month . '-01')->translatedFormat('F Y') }}</h3>
                <span class="text-sm text-gray-500">{{ __('db.Spent') }}: <b>Rs {{ number_format($items->sum('amount')) }}</b></span>
            </div>
            <ul class="divide-y divide-gray-100">
                @foreach ($items as $e)
                <li class="py-3 flex gap-3 items-start">
                    @if ($e->workPhotoUrl())<a href="{{ $e->workPhotoUrl() }}" target="_blank"><img src="{{ $e->workPhotoUrl() }}" alt="" loading="lazy" class="w-16 h-16 rounded-lg object-cover"></a>@endif
                    <div class="flex-1 min-w-0">
                        <p class="text-gray-800">{{ $e->title() }}</p>
                        <p class="text-xs text-gray-500">{{ $e->spent_on->translatedFormat('d M Y') }} · {{ $e->fund?->name() }}</p>
                    </div>
                    <div class="text-right whitespace-nowrap">
                        <p class="font-semibold">Rs {{ number_format($e->amount) }}</p>
                        @if ($e->receiptUrl())<a href="{{ $e->receiptUrl() }}" target="_blank" class="text-xs text-teal-700 underline">{{ __('db.Receipt') }}</a>@endif
                    </div>
                </li>
                @endforeach
            </ul>
        </div>
        @empty
        <p class="text-gray-500">{{ __('db.No expenses have been recorded yet.') }}</p>
        @endforelse
    </div>
</div>
</div>
</x-guest-layout>
