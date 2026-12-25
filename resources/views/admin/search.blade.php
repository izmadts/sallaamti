<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-lg text-gray-800">🔎 "{{ $q }}"</h2>
    </x-slot>

    <div class="max-w-4xl mx-auto px-3 sm:px-0 py-4 space-y-6">
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">People ({{ $users->count() }})</p>
            <div class="space-y-2">
                @forelse ($users as $u)
                    <a href="{{ route('admin.users.show', $u) }}" class="flex items-center gap-3 bg-white rounded-xl shadow-sm p-3 hover:-translate-y-0.5 transition">
                        <img src="{{ $u->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-gray-800">{{ $u->name }}</p>
                            <p class="text-xs text-gray-500 truncate">{{ $u->phone }} {{ $u->email ? '· ' . $u->email : '' }}</p>
                        </div>
                        @if ($u->nikahProfile)
                            <span class="text-xs font-semibold px-2 py-1 rounded-full bg-teal-50 text-teal-800">💍 #{{ $u->nikahProfile->id }} · {{ ucfirst($u->nikahProfile->verification_status) }}</span>
                        @endif
                        <span class="text-gray-300">›</span>
                    </a>
                @empty
                    <p class="text-sm text-gray-400">No people found.</p>
                @endforelse
            </div>
        </section>

        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Leads ({{ $leads->count() }})</p>
            <div class="space-y-2">
                @forelse ($leads as $l)
                    <a href="{{ route('admin.leads.show', $l) }}" class="flex items-center gap-3 bg-white rounded-xl shadow-sm p-3 hover:-translate-y-0.5 transition">
                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-gray-800">{{ $l->name }} <span class="text-xs text-gray-400">L{{ $l->id }}</span></p>
                            <p class="text-xs text-gray-500">{{ $l->phone }} · {{ $l->city }} · {{ $l->assignedTo?->name ?? 'Unassigned' }}</p>
                        </div>
                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::statusStyle($l->status) }}">{{ \App\Models\Lead::statusLabel($l->status) }}</span>
                        <span class="text-gray-300">›</span>
                    </a>
                @empty
                    <p class="text-sm text-gray-400">No leads found.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-admin-layout>
