@props(['lead'])

{{-- A lead's next-call date, coloured by how urgent it is (Lead::
     followUpUrgency()): red = overdue (with how many days), orange = today,
     green = upcoming, grey = none / finished lead. --}}
@php
    $urgency = $lead->followUpUrgency();
    $date = $lead->next_follow_up_at;
    $style = match ($urgency) {
        'overdue' => 'background:#fee2e2;color:#b91c1c;',
        'today' => 'background:#ffedd5;color:#c2410c;',
        'upcoming' => 'background:#dcfce7;color:#15803d;',
        default => 'background:#f3f4f6;color:#6b7280;',
    };
    $days = $urgency === 'overdue' ? (int) $date->copy()->startOfDay()->diffInDays(now()->startOfDay()) : 0;
@endphp
<span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full whitespace-nowrap" style="{{ $style }}">
    @if (!$date)
    📅 {{ __('db.No call date') }}
    @elseif ($urgency === 'overdue')
    ⏰ {{ $date->format('d M') }} · {{ trans_choice('db.:count day late|:count days late', $days, ['count' => $days]) }}
    @elseif ($urgency === 'today')
    📞 {{ __('db.Today') }}
    @else
    📅 {{ $date->format('d M') }}
    @endif
</span>
