<x-dynamic-component :component="auth()->check() ? 'app-layout' : 'guest-layout'" :title="__('db.Sallaamti Wall: Duas & Community')" :description="__('db.Duas, reminders, activities and updates from the Sallaamti community.')">
    @if (auth()->check())
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">🤲 {{ __('db.Sallaamti Wall') }}</h2>
    </x-slot>
    @endif

    {{-- Wall v2 (owner 26 Dec 2026): a slim title strip so posts start near the top, like a social feed.
         Logged-in members already get the page header, so they skip it. --}}
    @guest
    <div class="text-white" style="background: linear-gradient(120deg, var(--teal-dark, #0d4f4f), var(--teal, #0d6b6b) 60%, #b8962e)">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 py-3 flex items-center gap-3">
            <span class="text-2xl">🤲</span>
            <div class="min-w-0">
                <h1 class="text-base font-bold leading-6">{{ __('db.Sallaamti Wall') }}</h1>
                <p class="text-teal-50 text-xs opacity-90 truncate">{{ __('db.A place for the community to share duas, activities, events and sermons.') }}</p>
            </div>
        </div>
    </div>
    @endguest

    <div class="py-4 sm:py-6" style="background: #f0f2f5; min-height: 60vh">
        <div class="max-w-4xl mx-auto px-4 sm:px-6">
            <div class="flex flex-col lg:flex-row gap-6">

                {{-- Tag filter sidebar — horizontal scrollable chips on mobile,
                     a sticky vertical list on desktop. --}}
                <aside class="lg:w-56 lg:flex-shrink-0">
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-2 lg:p-3 lg:sticky lg:top-4">
                        <p class="hidden lg:block text-xs font-semibold text-gray-400 uppercase tracking-wide px-2 pt-1 pb-2">{{ __('db.Filter') }}</p>
                        <div class="flex lg:flex-col gap-2 lg:gap-1 overflow-x-auto lg:overflow-visible pb-1 lg:pb-0">
                            <a href="{{ route('wall.index') }}"
                                class="flex-shrink-0 px-3 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition {{ $activeTag === 'all' ? 'bg-teal-50 text-[--teal]' : 'text-gray-600 hover:bg-gray-50' }}">
                                🌐 {{ __('db.All') }}
                            </a>
                            <a href="{{ route('wall.index', ['tag' => 'dua']) }}"
                                class="flex-shrink-0 px-3 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition {{ $activeTag === 'dua' ? 'bg-teal-50 text-[--teal]' : 'text-gray-600 hover:bg-gray-50' }}">
                                🤲 {{ __('db.Duas') }}
                            </a>
                            @auth
                            <a href="{{ route('wall.index', ['tag' => 'following']) }}"
                                class="flex-shrink-0 px-3 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition {{ $activeTag === 'following' ? 'bg-teal-50 text-[--teal]' : 'text-gray-600 hover:bg-gray-50' }}">
                                👥 {{ __('db.Following') }}
                            </a>
                            @endauth
                            @foreach ($tags as $tag)
                            <a href="{{ route('wall.index', ['tag' => $tag]) }}"
                                class="flex-shrink-0 px-3 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition {{ $activeTag === $tag ? 'bg-teal-50 text-[--teal]' : 'text-gray-600 hover:bg-gray-50' }}">
                                #{{ $tag }}
                            </a>
                            @endforeach
                        </div>
                        @auth
                        <div class="border-t border-gray-100 mt-2 pt-2 lg:mt-2">
                            <a href="{{ route('wall.saved') }}"
                                class="flex-shrink-0 block px-3 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition {{ request()->routeIs('wall.saved') ? 'bg-teal-50 text-[--teal]' : 'text-gray-600 hover:bg-gray-50' }}">
                                🔖 {{ __('db.Saved') }}
                            </a>
                        </div>
                        @endauth
                    </div>
                </aside>

                {{-- Main feed --}}
                <div class="flex-1 min-w-0 max-w-[640px] space-y-4">

                    <x-module-nav module="wall" layout="bar" />

                    @auth
                    {{-- Write a post: General by default, or a dua request (levels plan) --}}
                    <form method="POST" action="{{ route('wall.store') }}" class="bg-white sm:rounded-2xl shadow-sm border-y sm:border border-gray-100 p-4 -mx-4 sm:mx-0" x-data="{ open: {{ old('body') || $errors->has('body') ? 'true' : 'false' }} }">
                        @csrf
                        {{-- Honeypot: hidden from real visitors, bots that auto-fill every field will trip it --}}
                        <div style="position:absolute;top:0;left:0;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none" aria-hidden="true">
                            <label for="wall_website">{{ __('db.Leave this field empty') }}</label>
                            <input type="text" name="website" id="wall_website" tabindex="-1" autocomplete="off">
                        </div>
                        <div class="flex items-center gap-3" x-show="!open">
                            <img src="{{ auth()->user()->avatarUrl() }}" alt="" class="w-10 h-10 rounded-full object-cover">
                            <button type="button" @click="open = true; $nextTick(() => $refs.body.focus())" class="flex-1 text-start text-sm text-gray-500 bg-gray-100 hover:bg-gray-200 rounded-full px-4 py-2.5 transition">{{ __("db.What's on your mind?") }}</button>
                        </div>
                        <div x-show="open" x-cloak>
                        <div class="flex items-center gap-3">
                            <img src="{{ auth()->user()->avatarUrl() }}" alt="" class="w-9 h-9 rounded-full object-cover">
                            <div class="flex gap-2 text-sm">
                                <label class="flex items-center gap-1 cursor-pointer"><input type="radio" name="kind" value="general" checked class="text-[--teal] focus:ring-[--teal]"> 💬 {{ __('db.General post') }}</label>
                                <label class="flex items-center gap-1 cursor-pointer"><input type="radio" name="kind" value="dua" class="text-[--teal] focus:ring-[--teal]"> 🤲 {{ __('db.Dua request') }}</label>
                            </div>
                        </div>
                        <textarea name="body" rows="3" maxlength="1000" required x-ref="body"
                            placeholder="{{ __("db.What's on your mind?") }}"
                            class="w-full mt-1.5 border-gray-300 rounded-lg text-sm focus:border-[--teal] focus:ring-[--teal]">{{ old('body') }}</textarea>
                        @error('body')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                        <div class="mt-2 flex items-center justify-between">
                            <label class="flex items-center gap-1.5 text-xs text-gray-500">
                                <input type="checkbox" name="is_anonymous" value="1" class="rounded text-[--teal] focus:ring-[--teal]">
                                {{ __('db.Post anonymously') }}
                            </label>
                            <button class="text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm hover:brightness-110 transition" style="background: var(--teal)">
                                {{ __('db.Share') }}
                            </button>
                        </div>
                        <p class="text-xs text-gray-400 mt-2">{{ __("db.Members at Level 3 and above post straight to the Wall. Newer members' posts are checked by our team first.") }}</p>
                        </div>
                    </form>
                    @else
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 text-center">
                        <p class="text-sm text-gray-600">{{ __('db.Join Sallaamti to share your own dua and react to posts.') }}</p>
                        <a href="{{ route('register') }}" class="inline-block mt-2 text-white text-sm font-semibold px-4 py-2 rounded-lg" style="background: var(--teal)">
                            {{ __('db.Join Free') }}
                        </a>
                    </div>
                    @endauth

                    <div id="dua-grid" class="space-y-3 sm:space-y-4">
                        @forelse ($paginated as $item)
                        @if ($item instanceof \App\Models\DuaRequest)
                        @include('dua-wall.partials.dua-card', ['dua' => $item])
                        @else
                        @include('dua-wall.partials.post-card', ['post' => $item])
                        @endif
                        @empty
                        <div class="text-center py-16">
                            <div class="text-5xl mb-3 opacity-40">🤲</div>
                            <p class="text-gray-500">{{ __('db.Nothing here yet, be the first to share something.') }}</p>
                        </div>
                        @endforelse
                    </div>

                    <div id="dua-scroll-sentinel" class="py-8 text-center">
                        <div id="dua-scroll-loading" class="hidden flex-col gap-3" aria-label="{{ __('db.Loading more…') }}">
                            @for ($k = 0; $k < 2; $k++)
                            <div class="bg-white sm:rounded-2xl border border-gray-100 p-4 animate-pulse text-start">
                                <div class="flex items-center gap-3"><div class="w-10 h-10 rounded-full bg-gray-200"></div><div class="flex-1 space-y-2"><div class="h-3 bg-gray-200 rounded w-1/3"></div><div class="h-2.5 bg-gray-100 rounded w-1/5"></div></div></div>
                                <div class="mt-4 space-y-2"><div class="h-3 bg-gray-100 rounded"></div><div class="h-3 bg-gray-100 rounded w-5/6"></div></div>
                                <div class="mt-4 h-40 bg-gray-100 rounded-xl"></div>
                            </div>
                            @endfor
                        </div>
                        <button id="dua-scroll-load-more" type="button" class="{{ $paginated->hasMorePages() ? '' : 'hidden' }} text-sm font-semibold px-6 py-2.5 rounded-lg border-2 hover:bg-teal-50 transition" style="color: var(--teal); border-color: var(--teal)">
                            {{ __('db.Load More') }} ↓
                        </button>
                        <p id="dua-scroll-end" class="hidden text-sm text-gray-400">{{ __("db.You've reached the end.") }}</p>
                    </div>
                </div>

            </div>
        </div>
    </div>

    @include('dua-wall.partials.wall-scripts', ['feedUrl' => route('wall.index'), 'paginated' => $paginated])

    <x-faq-section module="wall" />
</x-dynamic-component>
