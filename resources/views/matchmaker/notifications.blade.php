<x-matchmaker-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">🔔 {{ __('db.Notifications') }}</h2>
    </x-slot>

    <div class="max-w-3xl mx-auto space-y-2">
        @forelse ($notifications as $n)
            @php
                $d = $n->data;
                $title = $d['title'] ?? null;
                $text = $d['message'] ?? $d['body'] ?? '';
                $url = $d['url'] ?? null;
            @endphp
            <a @if ($url) href="{{ $url }}" @endif class="block bg-white rounded-xl shadow-sm p-4 {{ $url ? 'hover:-translate-y-0.5 transition' : '' }} {{ $n->read_at && $n->read_at->lt(now()->subSeconds(5)) ? '' : 'border-l-4 border-pink-600' }}">
                @if ($title)<p class="font-semibold text-gray-800">{{ $title }}</p>@endif
                <p class="text-sm text-gray-600">{{ $text }}</p>
                <p class="text-xs text-gray-400 mt-1">{{ $n->created_at->diffForHumans() }}</p>
            </a>
        @empty
            <p class="bg-white rounded-xl shadow-sm p-6 text-center text-gray-500">{{ __('db.No notifications yet.') }}</p>
        @endforelse
        {{ $notifications->links() }}
    </div>
</x-matchmaker-layout>
