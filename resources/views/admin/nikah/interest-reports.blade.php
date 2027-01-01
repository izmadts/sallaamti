<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <span class="text-gray-400">Nikah</span>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">🚩 Interest Reports</span>
        </div>
    </x-slot>

    {{-- Owner, 1 Jan 2027: members report interests from people who don't meet
         their requirements (App\Support\NikahInterestReports). 3 reports in 30
         days = a warning to the sender, 5 = sending paused for 7 days. --}}
    @php
        $failedNames = ['marital_status' => 'Marital status', 'age' => 'Age', 'education' => 'Education'];
    @endphp
    <div class="py-6">
        <div class="max-w-5xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">

            @if (session('status'))
            <div class="rounded-lg px-4 py-3 bg-green-50 text-green-800 text-sm font-semibold">✅ {{ session('status') }}</div>
            @endif
            @if (session('error'))
            <div class="rounded-lg px-4 py-3 bg-red-50 text-red-700 text-sm font-semibold">⚠️ {{ session('error') }}</div>
            @endif

            <div class="rounded-xl p-4 text-white shadow" style="background: linear-gradient(135deg, #be123c, #e11d48);">
                <p class="font-bold">Interests that didn't meet the receiver's requirements</p>
                <p class="text-sm opacity-90 mt-1">
                    Last {{ \App\Support\NikahInterestReports::WINDOW_DAYS }} days.
                    {{ \App\Support\NikahInterestReports::WARN_AT }} reports = warning sent to the member,
                    {{ \App\Support\NikahInterestReports::PAUSE_AT }} reports = sending paused for {{ \App\Support\NikahInterestReports::PAUSE_DAYS }} days.
                </p>
            </div>

            <div class="flex gap-2">
                <a href="{{ route('admin.nikah.interest-reports') }}"
                   class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:-translate-y-0.5 transition"
                   style="background: {{ $blockedOnly ? '#9ca3af' : '#e11d48' }}">All reported</a>
                <a href="{{ route('admin.nikah.interest-reports', ['show' => 'blocked']) }}"
                   class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:-translate-y-0.5 transition"
                   style="background: {{ $blockedOnly ? '#e11d48' : '#9ca3af' }}">⛔ Paused now</a>
            </div>

            @forelse ($senders as $p)
            @php
                $n = $counts[$p->id] ?? 0;
                $paused = $p->interest_blocked_until && $p->interest_blocked_until->isFuture();
            @endphp
            <div class="bg-white rounded-xl shadow p-4 border-l-4" style="border-color: {{ $paused ? '#e11d48' : ($n >= \App\Support\NikahInterestReports::WARN_AT ? '#f59e0b' : '#d1d5db') }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <a href="{{ route('admin.nikah.show', $p) }}" class="font-bold text-gray-800 hover:underline">
                            {{ $p->user?->name ?? 'Profile #'.$p->id }}
                        </a>
                        <span class="text-xs text-gray-500">#{{ $p->id }} · {{ $p->age }} · {{ ucfirst(str_replace('_', ' ', (string) $p->marital_status)) }} · {{ $p->education }}</span>
                        <div class="mt-1 flex flex-wrap gap-2">
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full text-white" style="background:#e11d48">{{ $n }} {{ \Illuminate\Support\Str::plural('report', $n) }}</span>
                            @if ($paused)
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-red-100 text-red-800">⛔ Paused until {{ $p->interest_blocked_until->timezone('Asia/Karachi')->format('d M Y, h:i A') }}</span>
                            @elseif ($n >= \App\Support\NikahInterestReports::WARN_AT)
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">⚠️ Warned</span>
                            @endif
                        </div>
                    </div>
                    @if ($paused)
                    <form method="POST" action="{{ route('admin.nikah.interest-reports.unblock', $p) }}"
                          onsubmit="return confirm('Let this member send interests again now?')">
                        @csrf
                        <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:-translate-y-0.5 transition shadow" style="background:#059669">🔓 Unblock</button>
                    </form>
                    @endif
                </div>

                @if (($recent[$p->id] ?? collect())->isNotEmpty())
                <ul class="mt-3 space-y-1 text-sm text-gray-700">
                    @foreach ($recent[$p->id]->take(5) as $r)
                    <li class="flex flex-wrap gap-x-2">
                        <span class="text-gray-400">{{ $r->created_at->timezone('Asia/Karachi')->format('d M') }}</span>
                        <span>by {{ $r->reporter?->user?->name ?? 'a member' }}</span>
                        @if ($r->failed)
                        <span class="text-rose-700">({{ collect($r->failed)->map(fn ($k) => $failedNames[$k] ?? $k)->implode(', ') }})</span>
                        @endif
                        @if ($r->note)
                        <span class="text-gray-500 italic">“{{ \Illuminate\Support\Str::limit($r->note, 120) }}”</span>
                        @endif
                    </li>
                    @endforeach
                </ul>
                @endif
            </div>
            @empty
            <div class="bg-white rounded-xl shadow p-8 text-center text-gray-500">🎉 No interest reports in the last {{ \App\Support\NikahInterestReports::WINDOW_DAYS }} days.</div>
            @endforelse
        </div>
    </div>
</x-admin-layout>
