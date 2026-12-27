<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.leads.index') }}" class="text-gray-400 hover:text-gray-600">Leads</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">🔒 Close Requests</span>
        </div>
    </x-slot>

    {{-- Owner, 25 Dec 2026: a counselor cannot close a lead alone. Read the
         reason (and the lead's last notes) before approving: a client who paid
         the counselor privately and is then "closed" is the fraud this stops. --}}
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

            {{-- Owner, 27 Dec 2026: a closed lead's client got back in touch with
                 a counselor who never held it. Approve = open again on their list. --}}
            @if ($reopenRequests->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border-l-4 p-4 space-y-3" style="border-color:#0d9488">
                <h3 class="font-bold text-gray-800">🔓 Reopen requests <span class="text-sm font-semibold text-teal-700">({{ $reopenRequests->count() }})</span></h3>
                <p class="text-xs text-gray-500">A closed lead's client contacted this counselor again. Approve to open the lead and put it on their list, with its old history.</p>
                @foreach ($reopenRequests as $rr)
                <div class="rounded-lg border border-teal-100 bg-teal-50/40 p-3 space-y-2">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            @if ($rr->lead)
                            <a href="{{ route('admin.leads.show', $rr->lead) }}" class="font-bold text-gray-800 hover:underline">#{{ $rr->lead->id }} · {{ $rr->lead->name }}</a>
                            <span class="ml-1 px-2 py-0.5 rounded-full text-xs font-semibold" style="{{ \App\Models\Lead::statusStyle($rr->lead->status) }}">{{ \App\Models\Lead::statusLabel($rr->lead->status, true) }}</span>
                            @else
                            <span class="text-gray-400">Lead deleted</span>
                            @endif
                        </div>
                        <div class="text-right text-xs text-gray-500">
                            <div>For <strong class="text-gray-700">{{ $rr->requester?->name ?? '—' }}</strong></div>
                            <div>{{ $rr->created_at->format('d M Y, h:i A') }}</div>
                        </div>
                    </div>
                    @if ($rr->note)
                    <div class="text-sm text-gray-700"><span class="font-semibold">Note:</span> {{ $rr->note }}</div>
                    @endif
                    <div class="flex flex-col sm:flex-row gap-2">
                        <form method="POST" action="{{ route('admin.leads.reopen-requests.approve', $rr) }}" class="flex-1 flex gap-2">
                            @csrf
                            <input type="text" name="review_note" placeholder="Note (optional)" class="flex-1 border-gray-300 rounded-md text-sm">
                            <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition" style="background:#0d9488">🔓 Reopen</button>
                        </form>
                        <form method="POST" action="{{ route('admin.leads.reopen-requests.reject', $rr) }}" class="flex-1 flex gap-2">
                            @csrf
                            <input type="text" name="review_note" required minlength="5" placeholder="Why not?" class="flex-1 border-gray-300 rounded-md text-sm">
                            <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition" style="background:#dc2626">↩️ Reject</button>
                        </form>
                    </div>
                </div>
                @endforeach
            </div>
            @endif

            <div class="flex flex-wrap gap-2">
                @foreach (['pending' => ['⏳ Waiting', '#d97706'], 'approved' => ['✅ Approved', '#059669'], 'rejected' => ['↩️ Not approved', '#dc2626'], 'cancelled' => ['✖️ Cancelled', '#6b7280']] as $key => [$label, $colour])
                <a href="{{ route('admin.leads.close-requests.index', ['state' => $key]) }}"
                    class="px-3 py-1.5 rounded-full text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition {{ $state === $key ? 'text-white' : 'bg-white text-gray-700' }}"
                    @if ($state === $key) style="background: {{ $colour }}" @endif>
                    {{ $label }} <span class="opacity-80">({{ (int) ($counts[$key] ?? 0) }})</span>
                </a>
                @endforeach
            </div>

            @forelse ($requests as $req)
            @php
                $lead = $req->lead;
                $fee = $lead ? \App\Support\NcClientState::verificationState($lead) : null;
                $recent = $lead ? $lead->timelineEvents()->with('matchmaker')->limit(4)->get() : collect();
            @endphp
            <div class="bg-white rounded-xl shadow-sm border-l-4 p-4 space-y-3" style="border-color: #d97706">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        @if ($lead)
                        <a href="{{ route('admin.leads.show', $lead) }}" class="text-base font-bold text-gray-800 hover:underline">#{{ $lead->id }} · {{ $lead->name }}</a>
                        <div class="text-xs text-gray-500 mt-0.5">
                            @if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@endif
                            {{ $lead->city ? '· ' . $lead->city : '' }}
                        </div>
                        @else
                        <span class="text-gray-400">Lead deleted</span>
                        @endif
                    </div>
                    <div class="text-right text-xs text-gray-500">
                        <div>By <strong class="text-gray-700">{{ $req->requester?->name ?? '—' }}</strong></div>
                        <div>{{ $req->created_at->format('d M Y, h:i A') }}</div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="px-2 py-0.5 rounded-full font-semibold" style="{{ \App\Models\Lead::statusStyle($req->from_status) }}">{{ \App\Models\Lead::statusLabel($req->from_status, true) }}</span>
                    <span class="text-gray-400">→</span>
                    <span class="px-2 py-0.5 rounded-full font-semibold" style="{{ \App\Models\Lead::statusStyle($req->to_status) }}">{{ \App\Models\Lead::statusLabel($req->to_status, true) }}</span>
                    @if ($fee === 'pending' || $fee === 'verified')
                    <span class="px-2 py-0.5 rounded-full font-semibold bg-red-100 text-red-700" title="This client has a registered profile: check the fee was paid to Sallaamti">⚠️ Profile {{ $fee }}: check the fee</span>
                    @endif
                </div>

                <div class="rounded-lg bg-amber-50 text-amber-900 text-sm px-3 py-2">
                    <span class="font-semibold">Reason:</span> {{ $req->reason }}
                </div>

                @if ($recent->isNotEmpty())
                <details class="text-xs text-gray-600">
                    <summary class="cursor-pointer font-semibold text-gray-500">Last notes on this lead</summary>
                    <ul class="mt-1 space-y-1">
                        @foreach ($recent as $event)
                        <li>• {{ $event->created_at?->format('d M') }} — {{ $event->description }} <span class="text-gray-400">({{ $event->matchmaker?->name ?? 'system' }})</span></li>
                        @endforeach
                    </ul>
                </details>
                @endif

                @if ($req->state === 'pending')
                <div class="flex flex-col sm:flex-row gap-2">
                    <form method="POST" action="{{ route('admin.leads.close-requests.approve', $req) }}" class="flex-1 flex gap-2">
                        @csrf
                        <input type="text" name="review_note" placeholder="Note (optional)" class="flex-1 border-gray-300 rounded-md text-sm">
                        <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition" style="background:#059669">✅ Approve</button>
                    </form>
                    <form method="POST" action="{{ route('admin.leads.close-requests.reject', $req) }}" class="flex-1 flex gap-2">
                        @csrf
                        <input type="text" name="review_note" required minlength="5" placeholder="Why not? (counselor sees this)" class="flex-1 border-gray-300 rounded-md text-sm">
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
                {{ $state === 'pending' ? '🎉 No counselor is waiting for a close approval.' : 'Nothing here.' }}
            </div>
            @endforelse

            {{ $requests->links() }}
        </div>
    </div>
</x-admin-layout>
