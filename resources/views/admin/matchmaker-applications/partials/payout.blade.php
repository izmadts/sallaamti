{{-- A counselor's payout account (from their application), with copy buttons.
     $app may be null (role given directly by admin: no payout details on file). --}}
@php
    $compact = $compact ?? false;
    $method = $app?->payout_method;
    $number = $app?->payout_account_number;
    $all = collect([
        $methodLabel($method) ? strip_tags($methodLabel($method)) : null,
        $app?->payout_bank_name,
        $app?->payout_account_title ? 'Title: ' . $app->payout_account_title : null,
        $number ? 'Account: ' . $number : null,
    ])->filter()->implode("\n");
@endphp
@if ($number)
    <div class="{{ $compact ? '' : 'mt-3' }} rounded-xl px-3 py-2 text-xs" style="background:#f5f3ff; border:1px solid #ddd6fe">
        <div class="flex items-center justify-between gap-2">
            <span class="font-bold" style="color:#5b21b6">{{ $methodLabel($method) ?? '💳 Account' }}@if ($app->payout_bank_name) · {{ $app->payout_bank_name }}@endif</span>
            <x-copy-button :value="$all" />
        </div>
        @if ($app->payout_account_title)
            <p class="text-gray-700">{{ $app->payout_account_title }}</p>
        @endif
        <p class="font-mono font-bold text-gray-800 flex items-center gap-1">{{ $number }} <x-copy-button :value="$number" /></p>
    </div>
@else
    <p class="{{ $compact ? '' : 'mt-3' }} text-xs text-gray-400">💳 No payout account on file</p>
@endif
