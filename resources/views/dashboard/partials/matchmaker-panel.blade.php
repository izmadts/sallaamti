{{-- One NC dashboard panel's clients, loaded when the card is opened
     (DashboardController::matchmakerPanel, Bad Gateway fix 29 Dec 2026). --}}
<div class="bg-white rounded-xl shadow-sm p-5 border-l-4" style="border-color: {{ $card['color'] }};">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h3 class="font-semibold text-gray-700">{{ $card['label'] }} <span class="text-gray-400 font-normal">({{ $card['count'] }})</span></h3>
        <a href="{{ $card['all'] }}" class="text-sm font-semibold hover:underline" style="color: {{ $card['color'] }};">{{ __('db.See all') }} →</a>
    </div>
    @if ($key === 'due' && $card['count'] > 0)
    <p class="text-xs text-gray-500 mb-3">{{ __("db.After each call press \"Call done? Update\": choose what happened and the next call date. The client leaves today's list. Closed removes them for good.") }}</p>
    @endif
    <div class="divide-y divide-gray-100">
        @forelse ($leads as $lead)
        <div class="py-3">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <a href="{{ route('matchmaker.clients.show', $lead) }}" class="font-medium text-gray-800 hover:underline">{{ $lead->name }}</a>
                    <span class="ml-1 text-[11px] px-2 py-0.5 rounded-full font-semibold" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">{{ \App\Models\Lead::statusLabel($lead->status, true) }}</span>
                    <p class="text-xs text-gray-500 mt-1">@if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else{{ $lead->email ?: '—' }}@endif</p>
                </div>
                <div class="text-right text-xs">
                    <p class="mb-1"><x-follow-up-date :lead="$lead" /></p>
                    <a href="{{ route('matchmaker.clients.show', $lead) }}" class="hover:underline" style="color: var(--mm-plum);">{{ __('db.Open') }} →</a>
                </div>
            </div>
            @if (in_array($key, ['due', 'new'], true))
            <x-lead-quick-update :lead="$lead" />
            @endif
        </div>
        @empty
        <p class="text-sm text-gray-400 py-2">{{ $card['empty'] }}</p>
        @endforelse
    </div>
    @if ($card['count'] > $leads->count())
    <a href="{{ $card['all'] }}" class="mt-3 block text-center text-sm font-semibold text-white rounded-lg py-2 hover:opacity-90 transition" style="background: {{ $card['color'] }};">{{ __('db.See all :count', ['count' => $card['count']]) }} →</a>
    @endif
</div>
