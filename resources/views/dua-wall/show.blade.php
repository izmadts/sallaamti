<x-dynamic-component :component="auth()->check() ? 'app-layout' : 'guest-layout'" :title="$title" :description="$description" :image="$image">
    {{-- A post's own page (owner 26 Dec 2026: "Facebook jaisa: post par click se us ka alag page"):
         full text, comments open, then a few more recent posts. --}}
    <div class="sticky top-0 z-30 bg-white/95 backdrop-blur border-b border-gray-100">
        <div class="max-w-[640px] mx-auto px-4 py-2.5 flex items-center gap-3">
            <a href="{{ url()->previous() !== url()->current() && str_contains(url()->previous(), '/wall') ? url()->previous() : route('wall.index') }}"
                class="w-9 h-9 rounded-full flex items-center justify-center hover:bg-gray-100 text-lg" aria-label="{{ __('db.Back to the Wall') }}">
                <span class="rtl:rotate-180 inline-block">←</span>
            </a>
            <p class="font-semibold text-gray-800 text-sm">{{ __('db.Post') }}</p>
            <a href="{{ route('wall.index') }}" class="ms-auto text-xs font-semibold text-[--teal] hover:underline">🤲 {{ __('db.Sallaamti Wall') }}</a>
        </div>
    </div>

    <div class="py-3 sm:py-5" style="background: #f0f2f5; min-height: 60vh">
        <div class="max-w-[640px] mx-auto px-4 sm:px-0 space-y-4">
            @include($partial, $partialData)

            @if (!empty($more) && $more->isNotEmpty())
            <h2 class="text-sm font-bold text-gray-600 px-1 pt-2">{{ __('db.More from the Wall') }}</h2>
            <div class="space-y-3 sm:space-y-4">
                @foreach ($more as $item)
                @if ($item instanceof \App\Models\DuaRequest)
                @include('dua-wall.partials.dua-card', ['dua' => $item])
                @else
                @include('dua-wall.partials.post-card', ['post' => $item])
                @endif
                @endforeach
            </div>
            <div class="text-center pb-6">
                <a href="{{ route('wall.index') }}" class="inline-block text-sm font-semibold px-5 py-2.5 rounded-lg text-white" style="background: var(--teal)">{{ __('db.See the whole Wall') }}</a>
            </div>
            @endif
        </div>
    </div>

    @include('dua-wall.partials.wall-scripts', ['feedUrl' => route('wall.index'), 'paginated' => $paginated])
</x-dynamic-component>
