{{-- «آج کے کام» (levels plan, part 2, owner 5 Dec 2026): today's tasks, the
     stars for each, the all-done bonus, the streak and today's verse/hadith. --}}
@php($d = $journey['daily'] ?? null)
@if ($d)
<div dir="rtl" class="rounded-2xl shadow-sm mb-6 bg-white" style="border:1px solid #e5e7eb; padding:16px">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap">
        <div style="font-size:17px; font-weight:800; color:#065f46">آج کے کام · {{ $d['done_count'] }}/{{ count($d['tasks']) }}</div>
        <div style="font-size:13px; color:#6b7280">⭐ آج {{ $d['stars_today'] }}/{{ $d['cap'] }} · 🔥 {{ $d['streak'] }} مکمل دن لگاتار</div>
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
        <p style="margin-top:10px; color:#065f46; font-weight:700">ماشاءاللہ! آج کے سب کام مکمل، +{{ $d['bonus'] }} ستارے بونس۔</p>
    @else
        <p style="margin-top:10px; font-size:12px; color:#6b7280">سب کام مکمل کریں تو +{{ $d['bonus'] }} ستارے بونس، اور لگاتار دنوں کا سلسلہ بڑھتا ہے۔ ہفتے میں ایک دن چھوٹ جائے تو سلسلہ نہیں ٹوٹتا۔</p>
    @endif

    @if ($d['content'])
        @php($read = collect($d['tasks'])->firstWhere('key', 'read')['done'] ?? false)
        <div style="margin-top:12px; border-radius:12px; background:#fffbeb; border:1px solid #f0d48a; padding:12px">
            <div style="font-size:12px; color:#8a6d1c; font-weight:700">{{ $d['content']['type'] === 'hadith' ? 'آج کی حدیث' : 'آج کی آیت' }}</div>
            @if ($d['content']['arabic_text'])<p style="font-size:20px; line-height:2; color:#064e3b; margin-top:4px" lang="ar">{{ $d['content']['arabic_text'] }}</p>@endif
            <p style="line-height:2; color:#374151">{{ $d['content']['translation'] }}</p>
            @if ($d['content']['reference'])<p style="font-size:12px; color:#8a6d1c">{{ $d['content']['reference'] }}</p>@endif
            @unless ($read)
            <form method="POST" action="{{ route('journey.tasks.read') }}" style="margin-top:8px">
                @csrf
                <button type="submit" style="background:#065f46; color:#fff; border-radius:10px; padding:8px 16px; font-weight:700">پڑھ لیا · +2 ⭐</button>
            </form>
            @endunless
        </div>
    @endif
</div>
@endif
