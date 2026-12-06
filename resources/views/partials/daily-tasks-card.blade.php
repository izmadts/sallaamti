{{-- «آج کے کام» (levels plan, part 2, owner 5 Dec 2026): today's tasks, the
     stars for each, the all-done bonus, the streak and today's verse/hadith. --}}
@php($d = $journey['daily'] ?? null)
@if ($d)
<div dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}" class="rounded-2xl shadow-sm mb-6 bg-white" style="border:1px solid #e5e7eb; padding:16px">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap">
        <div style="font-size:17px; font-weight:800; color:#065f46">{{ __('db.Today\'s tasks') }} · {{ $d['done_count'] }}/{{ count($d['tasks']) }}</div>
        <div style="font-size:13px; color:#6b7280">⭐ {{ __('db.Today') }} {{ $d['stars_today'] }}/{{ $d['cap'] }} · 🔥 {{ $d['streak'] }} {{ __('db.complete days in a row') }}</div>
    </div>
    <ul style="margin-top:10px; display:grid; gap:8px">
        @foreach ($d['tasks'] as $t)
        <li style="display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:12px; background:{{ $t['done'] ? '#ecfdf5' : '#f9fafb' }}">
            <span style="width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; flex-shrink:0; background:{{ $t['done'] ? '#059669' : '#e5e7eb' }}; color:#fff; font-size:14px">{{ $t['done'] ? '✓' : '' }}</span>
            <span style="flex:1; color:{{ $t['done'] ? '#065f46' : '#374151' }}; {{ $t['done'] ? 'text-decoration:line-through;' : '' }}">{{ $t['label_ur'] }}</span>
            <span style="font-size:12px; font-weight:700; color:#b8860b">+{{ $t['stars'] }} ⭐</span>
        </li>
        @endforeach
    </ul>
    @if ($d['all_done'])
        <p style="margin-top:10px; color:#065f46; font-weight:700">{{ __('db.MashaAllah! All of today\'s tasks are done:') }} +{{ $d['bonus'] }} {{ __('db.bonus stars.') }}</p>
    @else
        <p style="margin-top:10px; font-size:12px; color:#6b7280">{{ __('db.Finish them all for') }} +{{ $d['bonus'] }} {{ __('db.bonus stars, and your streak grows. Missing one day a week does not break it.') }}</p>
    @endif

    @if ($d['content'])
        @php($read = collect($d['tasks'])->firstWhere('key', 'read')['done'] ?? false)
        <div style="margin-top:12px; border-radius:12px; background:#fffbeb; border:1px solid #f0d48a; padding:12px">
            <div style="font-size:12px; color:#8a6d1c; font-weight:700">{{ $d['content']['type'] === 'hadith' ? __("db.Today's hadith") : __("db.Today's verse") }}</div>
            @if ($d['content']['arabic_text'])<p style="font-size:20px; line-height:2; color:#064e3b; margin-top:4px" lang="ar">{{ $d['content']['arabic_text'] }}</p>@endif
            <p style="line-height:2; color:#374151">{{ $d['content']['translation'] }}</p>
            @if ($d['content']['reference'])<p style="font-size:12px; color:#8a6d1c">{{ $d['content']['reference'] }}</p>@endif
            @unless ($read)
            <form method="POST" action="{{ route('journey.tasks.read') }}" style="margin-top:8px">
                @csrf
                <button type="submit" style="background:#065f46; color:#fff; border-radius:10px; padding:8px 16px; font-weight:700">{{ __('db.I\'ve read it') }} · +2 ⭐</button>
            </form>
            @endunless
        </div>
    @endif
</div>
@endif
