{{-- Teacher dashboard layout (owner, 25 Dec 2026 audit T1): teachers got the public
     website layout (site menu, newsletter, footer) and no teacher menu. Same shell as
     the Nikah Counselor desk, in indigo. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ ($isRtl ?? false) ? 'rtl' : 'ltr' }}" translate="no">

<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} — {{ __('db.Teacher') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            /* Kept the --mm-* names so every matchmaker view that already
               references them (dashboard, clients index/create/show) picks
               up this palette automatically without needing every inline
               style="" touched individually. */
            --mm-plum: #be185d;
            /* Tailwind pink-700 — active nav state, primary buttons */
            --mm-plum-dark: #831843;
            /* Tailwind pink-900 — sidebar background */
            --mm-plum-light: #db2777;
            /* Tailwind pink-600 */
            --mm-gold: #ec4899;
            /* Tailwind pink-500 — secondary accent buttons */
            --mm-gold-light: #f9a8d4;
            /* Tailwind pink-300 */
        }
    </style>
    {{-- Phones: fingers need 40px targets (audit G4, 25 Dec 2026) --}}
    <style>
        @media (max-width: 767px) {
            main button, main select, main input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=file]) { min-height: 40px; }
            main input[type=checkbox], main input[type=radio] { width: 20px; height: 20px; }
        }
    </style>
</head>

<body class="bg-gray-100 font-sans antialiased" x-data="{ sidebarOpen: false }">

    {{-- Mobile sidebar overlay --}}
    <div x-show="sidebarOpen" x-cloak class="fixed inset-0 z-20 bg-black/50 lg:hidden" @click="sidebarOpen = false"></div>

    <div class="flex h-screen overflow-hidden">

        {{-- ===== SIDEBAR ===== --}}
        <aside
            class="fixed inset-y-0 left-0 z-30 w-64 bg-indigo-900 text-white flex flex-col transform -translate-x-full transition-transform duration-200 ease-in-out
                   lg:static lg:translate-x-0"
            :class="{ '-translate-x-full': !sidebarOpen, 'translate-x-0': sidebarOpen }">

            {{-- Logo --}}
            <div class="flex items-center gap-3 px-5 py-5 border-b border-indigo-700">
                @if (file_exists(public_path('images/sallaamti-logo.png')))
                <img src="{{ asset('images/sallaamti-logo.png') }}" class="w-8 h-8 object-contain">
                @else
                <div class="w-8 h-8 bg-indigo-600 rounded-full flex items-center justify-center text-xs font-bold">S</div>
                @endif
                <div>
                    <p class="font-bold text-white leading-none">{{ __('db.Sallaamti') }}</p>
                    <p class="text-indigo-300 text-xs">{{ __('db.Teacher Desk') }}</p>
                </div>
            </div>

            {{-- Navigation --}}
            <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-0.5 text-sm">
                @php
                    $tLinks = [
                        ['teacher.schedule', 'teacher.schedule', '🗓️', __('db.My Schedule')],
                        ['teacher.groups.index', 'teacher.groups.*', '👥', __('db.My Groups')],
                        ['teacher.students.index', 'teacher.students.*', '🎓', __('db.My Students')],
                        ['teacher.courses.index', 'teacher.courses.index', '📖', __('db.My Courses')],
                    ];
                @endphp
                @foreach ($tLinks as [$r, $active, $icon, $label])
                <a href="{{ route($r) }}"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-lg transition
                          {{ request()->routeIs($active) ? 'bg-indigo-700 text-white' : 'text-indigo-100 hover:bg-indigo-800' }}">
                    <span class="text-base">{{ $icon }}</span> {{ $label }}
                </a>
                @endforeach
            </nav>

            {{-- Bottom: Back to site --}}
            <div class="px-3 py-4 border-t border-indigo-700 space-y-1">
                <a href="{{ route('dashboard') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg text-indigo-300 hover:bg-indigo-800 text-sm transition">
                    <span class="text-base">↩️</span> {{ __('db.Back to Site') }}
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-indigo-300 hover:bg-indigo-800 text-sm transition text-left">
                        <span class="text-base">🚪</span> {{ __('db.Logout') }}
                    </button>
                </form>
            </div>
        </aside>

        {{-- ===== MAIN CONTENT ===== --}}
        <div class="flex-1 flex flex-col overflow-hidden">

            {{-- Top bar --}}
            <header class="bg-white border-b border-gray-200 px-3 sm:px-4 py-3 flex items-center justify-between gap-2 flex-shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    {{-- Mobile menu toggle --}}
                    <button @click="sidebarOpen = !sidebarOpen" class="lg:hidden text-gray-500 hover:text-gray-700">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    {{-- Page title slot --}}
                    @isset($header)
                    <div>{{ $header }}</div>
                    @endisset
                </div>

                {{-- Matchmaker info --}}
                <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                    <x-language-switcher />
                    <span class="text-xs text-gray-400 hidden sm:block">{{ now()->format('d M Y') }}</span>
                    <img src="{{ Auth::user()->avatarUrl() }}" class="w-8 h-8 rounded-full object-cover">
                    <span class="text-sm text-gray-700 hidden sm:block">{{ Auth::user()->name }}</span>
                </div>
            </header>

            {{-- Scrollable page content --}}
            <main class="flex-1 overflow-y-auto p-3 sm:p-6">
                @if (isset($errors) && $errors->any())
                <div class="mb-6">
                    <x-alert type="error">
                        <strong>{{ __('db.Please fix the following before saving:') }}</strong>
                        <ul class="list-disc ms-5 mt-1">
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                </div>
                @endif
                <x-flash-messages />
                {{ $slot }}
            </main>
        </div>
    </div>

</body>

</html>
