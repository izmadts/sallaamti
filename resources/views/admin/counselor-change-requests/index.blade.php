<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.leads.index') }}" class="text-gray-400 hover:text-gray-600">Leads</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">🔁 Counselor Changes</span>
        </div>
    </x-slot>

    {{-- Owner, 25 Dec 2026: a member whose lead the office gave to a counselor
         asks here to move to another one. Approving moves the lead, and the
         verification commission then follows the new counselor. --}}
    <div class="py-6">
        <div class="max-w-5xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">

            @if (session('status'))
            <div class="rounded-lg px-4 py-3 bg-green-50 text-green-800 text-sm font-semibold">✅ {{ session('status') }}</div>
            @endif
            @if ($errors->any())
            <div class="rounded-lg px-4 py-3 bg-red-50 text-red-700 text-sm">
                @foreach ($errors->all() as $error)<p>⚠️ {{ $error }}</p>@endforeach
            </div>
            @endif

            <div class="rounded-lg bg-sky-50 text-sky-900 text-sm px-4 py-3">
                A member asked to leave their counselor. Before deciding, call the counselor (buttons on each card) and the client: was the counselor working with them? Was someone else asking them to switch? Approve moves the lead (and the commission) to the new counselor; Reject keeps it with the current one.
            </div>

            <div class="flex flex-wrap gap-2">
                @foreach (['pending' => ['⏳ Waiting', '#d97706'], 'approved' => ['✅ Approved', '#059669'], 'rejected' => ['↩️ Not approved', '#dc2626'], 'cancelled' => ['✖️ Replaced', '#6b7280']] as $key => [$label, $colour])
                <a href="{{ route('admin.leads.counselor-changes.index', ['state' => $key]) }}"
                    class="px-3 py-1.5 rounded-full text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition {{ $state === $key ? 'text-white' : 'bg-white text-gray-700' }}"
                    @if ($state === $key) style="background: {{ $colour }}" @endif>
                    {{ $label }} <span class="opacity-80">({{ (int) ($counts[$key] ?? 0) }})</span>
                </a>
                @endforeach
            </div>

            @forelse ($requests as $req)
            @php
                $lead = $req->lead;
                $profile = $lead?->nikahProfile;
            @endphp
            <div class="bg-white rounded-xl shadow-sm border-l-4 p-4 space-y-3" style="border-color: #0d6b6b">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        @if ($lead)
                        <a href="{{ route('admin.leads.show', $lead) }}" class="text-base font-bold text-gray-800 hover:underline">#{{ $lead->id }} · {{ $lead->name }}</a>
                        <div class="text-xs text-gray-500 mt-0.5">
                            @if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@endif
                            {{ $lead->city ? '· ' . $lead->city : '' }}
                        </div>
                        <x-lead-profile-links :lead="$lead" class="mt-2" />
                        @else
                        <span class="text-gray-400">Lead deleted</span>
                        @endif
                    </div>
                    <div class="text-right text-xs text-gray-500">
                        <div>Asked by <strong class="text-gray-700">{{ $req->member?->name ?? '—' }}</strong></div>
                        <div>{{ $req->created_at->format('d M Y, h:i A') }}</div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="px-2 py-1 rounded-lg bg-gray-100 font-semibold text-gray-700">👤 {{ $req->fromCounselor?->name ?? 'No counselor' }}</span>
                    @php $ncPhone = preg_replace('/\D+/', '', (string) $req->fromCounselor?->phone); $ncWa = str_starts_with($ncPhone, '0') ? '92' . substr($ncPhone, 1) : $ncPhone; @endphp
                    @if ($req->state === 'pending' && $ncPhone)
                    {{-- Owner, 31 Dec 2026: the admin asks the counselor before deciding. --}}
                    <a href="tel:{{ $ncPhone }}" class="px-2 py-1 rounded-lg text-white text-xs font-semibold hover:-translate-y-0.5 transition" style="background:#0d6b6b" title="Ask the counselor">📞 Ask NC</a>
                    <a href="https://wa.me/{{ $ncWa }}" target="_blank" rel="noopener" class="px-2 py-1 rounded-lg text-white text-xs font-semibold hover:-translate-y-0.5 transition" style="background:#22c55e">💬 NC WhatsApp</a>
                    @endif
                    <span class="text-gray-400">→</span>
                    <span class="px-2 py-1 rounded-lg font-semibold text-white" style="background:#0d6b6b">👤 {{ $req->toCounselor?->name ?? 'Self-service (no counselor)' }}</span>
                    @if ($profile && in_array($profile->payment_status, ['submitted', 'confirmed'], true))
                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">💵 Fee {{ $profile->payment_status }}</span>
                    @endif
                </div>

                @if ($req->state === 'pending')
                <div class="flex flex-col sm:flex-row gap-2">
                    <form method="POST" action="{{ route('admin.leads.counselor-changes.approve', $req) }}" class="flex-1 flex gap-2">
                        @csrf
                        <input type="text" name="review_note" placeholder="Note (optional)" class="flex-1 border-gray-300 rounded-md text-sm">
                        <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition" style="background:#059669">✅ Approve</button>
                    </form>
                    <form method="POST" action="{{ route('admin.leads.counselor-changes.reject', $req) }}" class="flex-1 flex gap-2">
                        @csrf
                        <input type="text" name="review_note" required minlength="5" placeholder="Why not? (the member sees this)" class="flex-1 border-gray-300 rounded-md text-sm">
                        <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition" style="background:#dc2626">↩️ Reject</button>
                    </form>
                </div>
                @else
                <p class="text-xs text-gray-500">
                    {{ ucfirst($req->state) }} {{ $req->reviewed_at?->format('d M Y, h:i A') }} {{ $req->reviewer ? 'by ' . $req->reviewer->name : '' }}{{ $req->review_note ? ' — ' . $req->review_note : '' }}
                </p>
                @endif
            </div>
            @empty
            <div class="bg-white rounded-xl shadow-sm p-8 text-center text-gray-500">
                {{ $state === 'pending' ? '🎉 No member is waiting for a counselor change.' : 'Nothing here.' }}
            </div>
            @endforelse

            {{ $requests->links() }}
        </div>
    </div>
</x-admin-layout>
