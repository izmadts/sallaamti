{{-- Invite friends (levels plan, referral stars). --}}
@php($r = $journey['referral'] ?? null)
@if ($r)
<div dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}" class="rounded-2xl shadow-sm mb-6 bg-white" style="border:1px solid #e5e7eb; padding:16px">
    <div style="font-size:17px; font-weight:800; color:#065f46">{{ __('db.Bring your friends to Sallaamti') }}</div>
    <p style="font-size:13px; color:#4b5563; margin-top:4px; line-height:1.9">
        {{ __('db.When a friend joins with your link you get 10 stars, 20 more after their first lesson, and 30 when their Nikah profile is verified or they make a first donation. Your friend gets 10 welcome stars. When you share a Wall post, each new person who opens it gives you 1 star (up to 5 a day).') }}
    </p>
    <div style="display:flex; gap:8px; margin-top:10px; flex-wrap:wrap; align-items:center">
        <input id="invite-link" readonly value="{{ $r['link'] }}" dir="ltr" style="flex:1; min-width:220px; border:1px solid #d1d5db; border-radius:10px; padding:8px 10px; font-size:13px">
        <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('invite-link').value); this.textContent=@js(__('db.Copied') . ' ✓')" style="background:#065f46; color:#fff; border-radius:10px; padding:8px 14px; font-weight:700">{{ __('db.Copy link') }}</button>
        <a href="https://wa.me/?text={{ urlencode(__('db.Assalamu alaikum! Quran classes, Islamic courses and more on Sallaamti, free. Join with my link:') . ' ' . $r['link']) }}" target="_blank" rel="noopener" style="background:#25d366; color:#fff; border-radius:10px; padding:8px 14px; font-weight:700">WhatsApp</a>
    </div>
    <p style="font-size:12px; color:#6b7280; margin-top:8px">{{ __('db.Code') }}: <b dir="ltr">{{ $r['code'] }}</b> · {{ $r['friends'] }} {{ __('db.friends joined') }} · {{ $r['opens'] }} {{ __('db.people opened your links') }}</p>
</div>
@endif
