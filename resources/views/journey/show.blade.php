<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">سلامتی کا سفر</h2></x-slot>
    <div dir="rtl" class="max-w-3xl mx-auto px-4 py-6">
        <div class="rounded-2xl shadow-sm" style="background:linear-gradient(135deg,#065f46,#022c22); border:1px solid #d4a017; padding:22px; color:#fdf6e3; text-align:center">
            <div style="width:110px; height:110px; margin:0 auto; border-radius:50%; border:6px solid {{ $j['level']['tier_color'] ?? '#d4a017' }}; display:flex; align-items:center; justify-content:center; font-size:{{ $j['level']['number'] >= 100 ? 40 : 52 }}px; font-weight:800; color:#f0d28c">{{ $j['level']['number'] }}</div>
            <div style="font-size:24px; font-weight:800; color:#f0d28c; margin-top:10px">لیول {{ $j['level']['number'] }} / {{ $j['level']['max'] ?? 100 }} · {{ $j['level']['name_ur'] }}</div>
            <div style="font-size:18px; margin-top:4px">⭐ {{ number_format($j['stars']) }} ستارے</div>
            @if ($j['level']['next_min'])
                <div style="background:rgba(255,255,255,.2); border-radius:8px; height:10px; margin:12px auto 4px; max-width:420px"><div style="background:#d4a017; height:10px; border-radius:8px; width:{{ min(100, round(($j['stars'] - $j['level']['min']) * 100 / max(1, $j['level']['next_min'] - $j['level']['min']))) }}%"></div></div>
                <div style="font-size:13px; opacity:.85">اگلے لیول ({{ $j['level']['next_number'] }}) تک {{ $j['level']['to_next'] }} ستارے</div>
            @endif
            <div style="font-size:12px; opacity:.7; margin-top:8px">{{ $j['note_ur'] }}</div>
        </div>

        <div class="grid grid-cols-3 gap-3" style="margin-top:16px; text-align:center">
            <div class="bg-white rounded-xl shadow-sm" style="padding:12px"><div style="font-size:24px; font-weight:800; color:#065f46">{{ $j['member_days'] }}</div><div style="font-size:12px; color:#6b7280">دن سے رکن</div></div>
            <div class="bg-white rounded-xl shadow-sm" style="padding:12px"><div style="font-size:24px; font-weight:800; color:#065f46">{{ $j['attendance']['streak'] }}</div><div style="font-size:12px; color:#6b7280">دن لگاتار حاضری</div></div>
            <div class="bg-white rounded-xl shadow-sm" style="padding:12px"><div style="font-size:24px; font-weight:800; color:#065f46">{{ $j['badges_earned'] }}</div><div style="font-size:12px; color:#6b7280">بیج</div></div>
        </div>

        <h3 style="font-size:20px; font-weight:800; color:#065f46; margin:22px 0 10px">میرے ماڈیولز</h3>
        <div style="display:flex; flex-wrap:wrap; gap:8px">
            @foreach ($j['modules'] as $m)
                <span style="padding:8px 14px; border-radius:999px; font-size:14px; {{ $m['joined'] ? 'background:#065f46; color:#fff' : 'background:#f3f4f6; color:#9ca3af' }}">{{ $m['label_ur'] }}{{ !empty($m['verified']) ? ' ✓' : '' }}{{ $m['joined'] ? '' : ' +' }}</span>
            @endforeach
        </div>

        <h3 style="font-size:20px; font-weight:800; color:#065f46; margin:22px 0 10px">میرے بیج</h3>
        <div class="grid grid-cols-3 gap-3">
            @foreach ($j['badges'] as $b)
                <div class="rounded-xl" style="padding:12px; text-align:center; {{ $b['earned'] ? 'background:#ecfdf5; border:2px solid #d4a017' : 'background:#f9fafb; border:1px solid #e5e7eb' }}">
                    <div style="font-size:28px; {{ $b['earned'] ? '' : 'filter:grayscale(1); opacity:.4' }}">⭐</div>
                    <div style="font-size:13px; font-weight:700; color:{{ $b['earned'] ? '#065f46' : '#9ca3af' }}">{{ $b['title_ur'] }}</div>
                    @if (! $b['earned'] && $b['target'] > 1)<div style="font-size:11px; color:#9ca3af">{{ $b['progress'] }} / {{ $b['target'] }}</div>@endif
                    @if ($b['private'])<div style="font-size:10px; color:#9ca3af">صرف آپ دیکھتے ہیں</div>@endif
                </div>
            @endforeach
        </div>

        @if ($j['stars_breakdown'])
        <h3 style="font-size:20px; font-weight:800; color:#065f46; margin:22px 0 10px">ستارے کہاں سے آئے</h3>
        <div class="bg-white rounded-xl shadow-sm" style="padding:12px">
            @foreach ($j['stars_breakdown'] as $p)
                <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid #f3f4f6; font-size:14px"><span>{{ $p['label_ur'] }} ({{ $p['count'] }})</span><span style="color:#8a6d1c; font-weight:700">⭐ {{ $p['stars'] }}</span></div>
            @endforeach
        </div>
        @endif
        <p style="font-size:12px; color:#9ca3af; margin-top:14px">ستارے سیکھنے (اسباق، کورس، کوئز)، خدمت (رضاکار، وال پر دعا) اور روز کی حاضری سے ملتے ہیں۔ عبادت والے چیلنج کا صرف بیج ملتا ہے، ستارے نہیں۔</p>
    </div>
</x-app-layout>
