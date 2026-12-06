{{-- Invite friends (levels plan, referral stars). --}}
@php($r = $journey['referral'] ?? null)
@if ($r)
<div dir="rtl" class="rounded-2xl shadow-sm mb-6 bg-white" style="border:1px solid #e5e7eb; padding:16px">
    <div style="font-size:17px; font-weight:800; color:#065f46">دوستوں کو سلامتی پر لائیں</div>
    <p style="font-size:13px; color:#4b5563; margin-top:4px; line-height:1.9">
        آپ کے لنک سے کوئی دوست شامل ہو تو آپ کو 10 ستارے، پہلا سبق مکمل کرنے پر 20، اور نکاح پروفائل کی تصدیق یا پہلے عطیے پر 30 ستارے۔ دوست کو بھی 10 ستارے خوش آمدید کے۔
        وال کی کوئی پوسٹ شیئر کریں تو ہر نئے کھولنے والے پر 1 ستارہ (روز زیادہ سے زیادہ 5)۔
    </p>
    <div style="display:flex; gap:8px; margin-top:10px; flex-wrap:wrap; align-items:center">
        <input id="invite-link" readonly value="{{ $r['link'] }}" dir="ltr" style="flex:1; min-width:220px; border:1px solid #d1d5db; border-radius:10px; padding:8px 10px; font-size:13px">
        <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('invite-link').value); this.textContent='کاپی ہو گیا ✓'" style="background:#065f46; color:#fff; border-radius:10px; padding:8px 14px; font-weight:700">لنک کاپی کریں</button>
        <a href="https://wa.me/?text={{ urlencode('السلام علیکم! سلامتی پر قرآن، دین کے کورس اور بہت کچھ مفت ہے۔ میرے لنک سے شامل ہوں: ' . $r['link']) }}" target="_blank" rel="noopener" style="background:#25d366; color:#fff; border-radius:10px; padding:8px 14px; font-weight:700">واٹس ایپ</a>
    </div>
    <p style="font-size:12px; color:#6b7280; margin-top:8px">کوڈ: <b dir="ltr">{{ $r['code'] }}</b> · {{ $r['friends'] }} دوست شامل ہوئے · {{ $r['opens'] }} لوگوں نے آپ کے لنک کھولے</p>
</div>
@endif
