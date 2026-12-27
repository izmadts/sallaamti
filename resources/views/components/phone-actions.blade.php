@props(['phone', 'lead' => null])

{{-- Owner, 25 Dec 2026 ("NC koi fraud na kar paye"): pass :lead in the
     Nikah Counselor panel. Then every Call / WhatsApp tap is logged on the
     lead's timeline (and a New lead becomes Contacted), and a counselor who
     is not office staff sees the number masked (0345•••4567) with only the
     Call and WhatsApp buttons, so every contact goes through the log.
     Owner, 27 Dec 2026: the admin lead pages pass :lead too (logged through
     admin.leads.contact), staff who see the full number can copy it (also
     logged), and a New lead shows "✓ Contacted" straight after the tap. --}}
@if ($phone && $lead)
@php
    $digits = preg_replace('/\D+/', '', $phone);
    $shown = \App\Support\LeadGuard::phoneForViewer($lead);
    $canCopy = $shown === $phone;
    $contactUrl = request()->routeIs('admin.*') ? route('admin.leads.contact', $lead) : route('matchmaker.clients.contact', $lead);
    $wasNew = $lead->status === 'new';
@endphp
<span class="inline-flex flex-wrap items-center gap-1.5 align-middle" onclick="event.stopPropagation()"
    x-data="{
        contacted: false,
        copied: false,
        log(action) {
            fetch(@js($contactUrl), {
                method: 'POST', keepalive: true,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content },
                body: JSON.stringify({ action })
            }).then(r => r.ok ? r.json() : null).then(d => {
                if (d && @js($wasNew) && d.status && d.status !== 'new') this.contacted = true;
            }).catch(() => {});
        },
        copy() {
            navigator.clipboard.writeText(@js($phone).replace(/[\s-]/g, ''));
            this.copied = true; setTimeout(() => this.copied = false, 1500);
            this.log('copy');
        }
    }">
    @if ($canCopy)
        <button type="button" @click.prevent.stop="copy()"
            class="inline-flex items-center gap-1 rounded px-1 -mx-1 font-mono hover:bg-gray-100 hover:text-gray-900 transition"
            title="{{ __('db.Tap to copy') }}">
            {{ $shown }}
            <span x-show="!copied" class="text-gray-400">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
            </span>
            <span x-show="copied" x-cloak class="text-xs font-semibold font-sans" style="color: #16a34a;">✓ {{ __('db.Copied!') }}</span>
        </button>
    @else
        <span class="font-mono">{{ $shown }}</span>
    @endif
    <a href="tel:{{ $digits }}" @click="log('call')"
        class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-0.5 rounded-full text-white shadow-sm hover:-translate-y-0.5 hover:opacity-90 transition"
        style="background: #0d6b6b;" title="{{ __('db.Call') }}">📞 {{ __('db.Call') }}</a>
    <a href="{{ whatsapp_link(null, $phone) }}" target="_blank" rel="noopener" @click="log('whatsapp')"
        class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-0.5 rounded-full text-white shadow-sm hover:-translate-y-0.5 hover:opacity-90 transition"
        style="background: #25D366;" title="{{ __('db.Open in WhatsApp') }}">💬 WhatsApp</a>
    <span x-show="contacted" x-cloak class="inline-flex items-center text-xs font-semibold px-2 py-0.5 rounded-full"
        style="background: #e0e7ff; color: #3730a3;">✓ {{ \App\Models\Lead::statusLabel('reached', true) }}</span>
</span>
@elseif ($phone)

{{-- A phone number shown anywhere staff work with clients (admin Nikah/lead
     pages and the Nikah Counselor panel). Owner, 24 Dec 2026: tapping the
     number copies it, and a separate green WhatsApp button opens the chat
     directly — the same two actions the NC mobile app has on a client.
     whatsapp_link()/normalize_whatsapp_number() keep the digit handling
     (local 0XXX vs +92, spaces/dashes) in one place.
     Clicks stop here, so it is safe inside a clickable row or card. --}}
<span class="inline-flex flex-wrap items-center gap-1.5 align-middle" onclick="event.stopPropagation()">
    <button type="button"
        x-data="{ copied: false }"
        @click.prevent.stop="navigator.clipboard.writeText(@js($phone).replace(/[\s-]/g, '')); copied = true; setTimeout(() => copied = false, 1500)"
        class="inline-flex items-center gap-1 rounded px-1 -mx-1 hover:bg-gray-100 hover:text-gray-900 transition"
        title="{{ __('db.Tap to copy') }}">
        <span>📞</span>
        <span>{{ $phone }}</span>
        <span x-show="!copied" class="text-gray-400">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
        </span>
        <span x-show="copied" x-cloak class="text-xs font-semibold" style="color: #16a34a;">✓ {{ __('db.Copied!') }}</span>
    </button>
    <a href="{{ whatsapp_link(null, $phone) }}" target="_blank" rel="noopener"
        class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-0.5 rounded-full text-white shadow-sm hover:-translate-y-0.5 hover:opacity-90 transition"
        style="background: #25D366;" title="{{ __('db.Open in WhatsApp') }}">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35zM12.05 21.5h-.01a9.4 9.4 0 01-4.79-1.31l-.34-.2-3.56.93.95-3.47-.22-.36a9.39 9.39 0 01-1.44-5.01c0-5.19 4.23-9.42 9.43-9.42 2.52 0 4.88.98 6.66 2.76a9.36 9.36 0 012.76 6.67c0 5.2-4.23 9.42-9.43 9.42zm8.02-17.44A11.3 11.3 0 0012.05.75C5.8.75.72 5.83.72 12.08c0 2 .52 3.95 1.52 5.66L.62 23.25l5.65-1.48a11.3 11.3 0 005.41 1.38h.01c6.25 0 11.33-5.08 11.33-11.33 0-3.03-1.18-5.87-3.32-8.01z"/></svg>
        WhatsApp
    </a>
</span>
@else
<span class="text-gray-400">—</span>
@endif
