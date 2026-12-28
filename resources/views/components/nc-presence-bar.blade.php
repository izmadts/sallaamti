{{-- Owner, 28 Dec 2026 (NC attendance, Hissa 1): Online / Break / Offline on
     the web counselor panel, the same as the NC app. The tab's focus and blur
     are sent as app_foreground / app_background, every 15 minutes or when
     going Offline. --}}
@php
    $ncUser = auth()->user();
    $ncShow = $ncUser && \App\Support\NcWork::isCounselor($ncUser);
    $ncPresence = $ncShow ? \App\Support\NcPresence::payload($ncUser) : null;
@endphp
@if ($ncShow)
<div x-data="ncPresenceBar(@js($ncPresence))" x-init="init()" class="mb-5">
    <div class="rounded-xl shadow-sm p-3 sm:p-4 flex flex-wrap items-center gap-3 text-white transition"
         :style="'background:' + ({online: '#059669', break: '#d97706', offline: '#6b7280'})[state]">
        <div class="flex items-center gap-2 min-w-0">
            <span class="w-3 h-3 rounded-full bg-white" :class="state === 'online' ? 'animate-pulse' : 'opacity-60'"></span>
            <div class="min-w-0">
                <p class="font-bold leading-tight" x-text="label()"></p>
                <p class="text-xs opacity-90" x-show="state === 'break' && breakReason" x-text="reasonLabel(breakReason)"></p>
                <p class="text-xs opacity-90" x-show="state === 'offline'">{{ __('db.Press Online when you start work.') }}</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2 ms-auto">
            <button type="button" @click="go('online')" :disabled="busy || state === 'online'"
                class="px-4 py-2 rounded-lg text-sm font-bold bg-white text-emerald-700 shadow hover:-translate-y-0.5 transition disabled:opacity-50 disabled:hover:translate-y-0">🟢 {{ __('db.Online') }}</button>
            <button type="button" @click="breakOpen = !breakOpen" :disabled="busy || state === 'offline'"
                class="px-4 py-2 rounded-lg text-sm font-bold bg-white text-amber-700 shadow hover:-translate-y-0.5 transition disabled:opacity-50 disabled:hover:translate-y-0">☕ {{ __('db.Break') }}</button>
            <button type="button" @click="go('offline')" :disabled="busy || state === 'offline'"
                class="px-4 py-2 rounded-lg text-sm font-bold bg-white text-gray-700 shadow hover:-translate-y-0.5 transition disabled:opacity-50 disabled:hover:translate-y-0">⚫ {{ __('db.Offline') }}</button>
        </div>
        <div x-show="breakOpen" x-cloak class="w-full flex flex-wrap gap-2 pt-1">
            <span class="text-sm font-semibold self-center">{{ __('db.Why are you taking a break?') }}</span>
            <template x-for="r in reasons" :key="r.value">
                <button type="button" @click="go('break', r.value)" class="px-3 py-1.5 rounded-full text-sm font-semibold bg-white/90 text-amber-800 hover:bg-white transition" x-text="r.label"></button>
            </template>
        </div>
    </div>
    <p x-show="error" x-cloak class="mt-2 text-sm font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2" x-text="error"></p>
    <p x-show="message" x-cloak class="mt-2 text-sm font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2" x-text="message"></p>

    {{-- First time: how activity is recorded, before anything is. --}}
    <div x-show="consentOpen" x-cloak class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-5 space-y-4">
            <h3 class="text-lg font-bold text-gray-800">🛡️ {{ __('db.How your work is recorded') }}</h3>
            <p class="text-sm text-gray-600 leading-relaxed" x-text="consentText"></p>
            <div class="flex gap-2 justify-end">
                <button type="button" @click="consentOpen = false; pending = null" class="px-4 py-2 rounded-lg text-sm font-semibold bg-gray-100 text-gray-700 hover:bg-gray-200">{{ __('db.Not now') }}</button>
                <button type="button" @click="acceptConsent()" class="px-4 py-2 rounded-lg text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 hover:-translate-y-0.5 transition">{{ __('db.I understand') }}</button>
            </div>
        </div>
    </div>
</div>

<script>
function ncPresenceBar(initial) {
    const KEY = 'nc_activity_queue_{{ $ncUser->id }}';
    const headers = {'Content-Type': 'application/json', 'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content};
    return {
        state: initial.state, breakReason: initial.break_reason, reasons: initial.break_reasons,
        consentNeeded: initial.consent_needed, consentText: initial.consent_text, needsLocation: initial.needs_location,
        busy: false, error: '', message: '', breakOpen: false, consentOpen: false, pending: null,
        labels: {online: @js(__('db.You are Online')), break: @js(__('db.On a break')), offline: @js(__('db.You are Offline'))},
        label() { return this.labels[this.state] || this.state; },
        reasonLabel(v) { return (this.reasons.find(r => r.value === v) || {}).label || v; },
        init() {
            window.addEventListener('focus', () => this.queue('app_foreground'));
            window.addEventListener('blur', () => this.queue('app_background'));
            setInterval(() => this.flush(), 15 * 60 * 1000);
            window.addEventListener('pagehide', () => this.flush(true));
        },
        queue(type) {
            if (this.state === 'offline') return;
            const q = JSON.parse(localStorage.getItem(KEY) || '[]');
            q.push({type, happened_at: new Date().toISOString()});
            localStorage.setItem(KEY, JSON.stringify(q.slice(-200)));
        },
        flush(keepalive = false) {
            const q = JSON.parse(localStorage.getItem(KEY) || '[]');
            if (!q.length) return;
            localStorage.removeItem(KEY);
            fetch(@js(route('matchmaker.activity.batch')), {method: 'POST', headers, keepalive, body: JSON.stringify({events: q})})
                .then(r => { if (!r.ok && r.status !== 422) throw r; })
                .catch(() => { const back = JSON.parse(localStorage.getItem(KEY) || '[]'); localStorage.setItem(KEY, JSON.stringify(q.concat(back).slice(-200))); });
        },
        acceptConsent() { this.consentOpen = false; this.consentNeeded = false; const p = this.pending; this.pending = null; if (p) this.send(p.state, p.reason, true); },
        go(state, reason = null) {
            this.error = ''; this.message = '';
            if (this.consentNeeded) { this.pending = {state, reason}; this.consentOpen = true; return; }
            this.send(state, reason, false);
        },
        async send(state, reason, consent) {
            const body = {state, reason, consent};
            if (state === 'online' && this.state === 'offline' && this.needsLocation) {
                try {
                    const pos = await new Promise((ok, no) => navigator.geolocation.getCurrentPosition(ok, no, {enableHighAccuracy: true, timeout: 15000}));
                    body.lat = pos.coords.latitude; body.lng = pos.coords.longitude;
                } catch (e) {
                    this.error = @js(__('db.Turn on location so we can check you are at the office, then press Online again.'));
                    return;
                }
            }
            if (state === 'offline') this.flush();
            this.busy = true;
            try {
                const r = await fetch(@js(route('matchmaker.presence.update')), {method: 'POST', headers, body: JSON.stringify(body)});
                const data = await r.json().catch(() => ({}));
                if (!r.ok) {
                    this.error = data.errors ? Object.values(data.errors).flat()[0] : (data.message || @js(__('db.Something went wrong. Please try again.')));
                    if (data.errors && data.errors.consent) { this.consentNeeded = true; }
                    return;
                }
                this.state = data.state; this.breakReason = data.break_reason; this.consentNeeded = data.consent_needed;
                this.needsLocation = data.needs_location; this.breakOpen = false; this.message = data.message || '';
                setTimeout(() => this.message = '', 4000);
            } catch (e) {
                this.error = @js(__('db.No internet connection. Please try again.'));
            } finally { this.busy = false; }
        },
    };
}
</script>
@endif
