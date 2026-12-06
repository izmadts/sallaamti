<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    {{ __('db.Welcome back, :name', ['name' => Auth::user()->name]) }} 👋
                </h2>
                <div class="flex items-center gap-2 mt-0.5">
                    <p class="text-sm text-gray-500">{{ now()->format('l, d F Y') }}</p>
                    @if (Auth::user()->current_streak > 0)
                    <span class="text-xs font-bold px-2 py-0.5 rounded-full text-white" style="background: var(--gold)">
                        🔥 {{ Auth::user()->current_streak }} {{ Str::plural('day', Auth::user()->current_streak) }} {{ __('db.streak') }}
                    </span>
                    @endif
                </div>
            </div>
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-2">
                <img src="{{ Auth::user()->avatarUrl() }}" loading="lazy" class="w-10 h-10 rounded-full object-cover border-2 border-teal-600">
            </a>
        </div>
    </x-slot>

    @isset($journey)
    {{-- «سلامتی کا سفر» card (owner, 2 Dec 2026): level + stars + next level --}}
    <a href="{{ route('journey.show') }}" dir="rtl" class="block rounded-2xl shadow-sm mb-6" style="background:linear-gradient(135deg,#065f46,#022c22); border:1px solid #d4a017; padding:16px; color:#fdf6e3">
        <div style="display:flex; align-items:center; gap:14px">
            <div style="width:62px; height:62px; border-radius:50%; border:4px solid {{ $journey['level']['tier_color'] ?? '#d4a017' }}; display:flex; align-items:center; justify-content:center; font-size:{{ $journey['level']['number'] >= 100 ? 20 : 26 }}px; font-weight:800; color:#f0d28c; flex-shrink:0">{{ $journey['level']['number'] }}</div>
            <div style="flex:1; min-width:0">
                <div style="font-size:18px; font-weight:800; color:#f0d28c">سلامتی کا سفر · لیول {{ $journey['level']['number'] }} / {{ $journey['level']['max'] ?? 100 }} «{{ $journey['level']['name_ur'] }}»</div>
                <div style="font-size:14px">⭐ {{ number_format($journey['stars']) }} ستارے · {{ $journey['member_days'] }} دن سے رکن · 🔥 {{ $journey['attendance']['streak'] }} دن لگاتار</div>
                @if ($journey['level']['next_min'])
                <div style="background:rgba(255,255,255,.2); border-radius:8px; height:8px; margin-top:8px"><div style="background:#d4a017; height:8px; border-radius:8px; width:{{ min(100, round(($journey['stars'] - $journey['level']['min']) * 100 / max(1, $journey['level']['next_min'] - $journey['level']['min']))) }}%"></div></div>
                <div style="font-size:12px; margin-top:4px; opacity:.85">اگلے لیول ({{ $journey['level']['next_number'] }}) تک {{ $journey['level']['to_next'] }} ستارے</div>
                @endif
            </div>
        </div>
    </a>
    @include('partials.daily-tasks-card')
    @include('partials.invite-card')
    @endisset

    {{-- Nudge toward a real, known password — either a Nikah Counselor set
         a temporary one for this account, or it was never asked for one at
         all (e.g. signed up via phone/OTP), so right now only OTP/PIN can
         get back in. Dismissible via Ignore (session-only, like the banner
         below); reappears on future visits until they actually set one. --}}
    @if (Auth::user()->must_change_password)
    <div x-data="{ show: true }" x-show="show" x-cloak
        class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-sm w-full p-6">
            <div class="text-3xl mb-3">🔑</div>
            <h3 class="font-semibold text-gray-800 text-lg mb-2">{{ __('db.Set Your Own Password') }}</h3>
            <p class="text-sm text-gray-600 mb-5">
                @if (Auth::user()->has_real_password)
                {{ __('db.Your Nikah Counselor set up a temporary password for you. For your account\'s security, please choose your own password.') }}
                @else
                {{ __('db.For your account\'s security, please set a password. You can then log in with it any time, using either your phone number or email.') }}
                @endif
            </p>
            <div class="flex items-center justify-end gap-3">
                <button type="button" @click="show = false" class="text-sm text-gray-500 hover:text-gray-700">{{ __('db.Ignore') }}</button>
                <a href="{{ route('profile.edit') }}#update-password" class="bg-teal-600 text-white text-sm font-semibold px-4 py-2 rounded-lg hover:bg-teal-700 transition">{{ __('db.Change Password') }}</a>
            </div>
        </div>
    </div>
    @endif

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

        {{-- Nikah verification status banner — shown once payment has been
             dealt with (paid, submitted for review, or waived), so this
             isn't shown to someone who hasn't even started the payment
             step yet (the small module card below already covers that
             state). Reappears on every dashboard visit until admin
             approves — x-data isn't persisted anywhere, so a client-side
             close only lasts for the current page view, not permanently. --}}
        @if ($nikahProfile && in_array($nikahProfile->payment_status, ['submitted', 'confirmed']) && $nikahProfile->verification_status !== 'rejected')
        <div x-data="{ show: true }" x-show="show" x-cloak class="mb-6">
            @if ($nikahProfile->verification_status === 'verified')
            <div class="relative bg-green-50 border border-green-200 rounded-xl p-5 flex items-center justify-between gap-4 flex-wrap">
                <div class="flex items-center gap-3">
                    <span class="text-3xl">✅</span>
                    <div>
                        <p class="font-semibold text-green-800">{{ __('db.Your Nikah profile has been approved!') }}</p>
                        <p class="text-sm text-green-700">{{ __('db.Start browsing verified matches now.') }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('nikah.browse') }}" class="bg-green-600 text-white text-sm font-semibold px-4 py-2 rounded-lg hover:bg-green-700 transition">
                        {{ __('db.Check Profiles Now') }} →
                    </a>
                    <button type="button" @click="show = false" class="text-green-600 hover:text-green-800 text-2xl leading-none flex-shrink-0" aria-label="Dismiss">&times;</button>
                </div>
            </div>
            @else
            <div class="relative bg-yellow-50 border border-yellow-200 rounded-xl p-5 flex items-center justify-between gap-4 flex-wrap">
                <div class="flex items-center gap-3">
                    <span class="text-3xl">⏳</span>
                    <div>
                        <p class="font-semibold text-yellow-800">{{ __('db.Your Nikah profile is under review') }}</p>
                        <p class="text-sm text-yellow-700">{{ __('db.Our team is verifying your details. We\'ll notify you once approved.') }}</p>
                    </div>
                </div>
                <button type="button" @click="show = false" class="text-yellow-600 hover:text-yellow-800 text-2xl leading-none flex-shrink-0" aria-label="Dismiss">&times;</button>
            </div>
            @endif
        </div>
        @endif

        {{-- A phone-only or email-only account is how two separate accounts
             for the same person end up getting created later — e.g. signing
             up with email+password once, then with phone+OTP another time,
             with no way for either to know about the other. Closing the gap
             right after signup (rather than only at the point a duplicate
             would've been created) is the real fix; dismissible per visit,
             same as the banner above. --}}
        @if (!Auth::user()->phone || !Auth::user()->email)
        <div x-data="{ show: true }" x-show="show" x-cloak class="mb-6">
            <div class="relative bg-blue-50 border border-blue-200 rounded-xl p-5 flex items-center justify-between gap-4 flex-wrap">
                <div class="flex items-center gap-3">
                    <span class="text-3xl">🔗</span>
                    <div>
                        <p class="font-semibold text-blue-800">
                            @if (!Auth::user()->phone)
                            {{ __('db.Add your mobile number') }}
                            @else
                            {{ __('db.Add your email address') }}
                            @endif
                        </p>
                        <p class="text-sm text-blue-700">
                            {{ __('db.So you can always log in with either one, and so you never end up with two separate accounts.') }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('profile.edit') }}" class="bg-blue-600 text-white text-sm font-semibold px-4 py-2 rounded-lg hover:bg-blue-700 transition">
                        {{ __('db.Add Now') }} →
                    </a>
                    <button type="button" @click="show = false" class="text-blue-600 hover:text-blue-800 text-2xl leading-none flex-shrink-0" aria-label="Dismiss">&times;</button>
                </div>
            </div>
        </div>
        @endif

        <div class="flex gap-6 items-start">

        <x-dashboard-sidebar :nikahProfile="$nikahProfile" />

        <div class="flex-1 min-w-0 space-y-6">

        {{-- Stats Row --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <a href="{{ route('courses.my-learning') }}" class="bg-white rounded-lg shadow-sm p-5 text-center hover:shadow-lg hover:-translate-y-1 transition-all duration-150 border-l-4 border-green-500">
                <div class="text-3xl font-bold text-gray-800">{{ $enrollments->count() + $skillsEnrollments->count() }}</div>
                <div class="text-sm text-gray-500 mt-1">{{ __('db.Courses Enrolled') }}</div>
            </a>
            <a href="{{ route('certificate.index') }}" class="bg-white rounded-lg shadow-sm p-5 text-center hover:shadow-lg hover:-translate-y-1 transition-all duration-150 border-l-4 border-yellow-500">
                <div class="text-3xl font-bold text-gray-800">{{ $certificates->count() }}</div>
                <div class="text-sm text-gray-500 mt-1">{{ __('db.Certificates') }}</div>
            </a>
            <a href="{{ route('quran-live.my-class') }}" class="bg-white rounded-lg shadow-sm p-5 text-center hover:shadow-lg hover:-translate-y-1 transition-all duration-150 border-l-4 border-blue-500">
                <div class="text-3xl font-bold text-gray-800">{{ $liveSubscriptions->count() }}</div>
                <div class="text-sm text-gray-500 mt-1">{{ __('db.Live Classes Active') }}</div>
            </a>
            {{-- QA fix: this used to hard-link to Nikah interests even though
                 $unreadCount covers every module's notifications — a member
                 with an unread donation/counseling/support notification but
                 no Nikah profile (or the module disabled) got a crash.
                 Points at the actual notifications panel further down this
                 same page instead. --}}
            <a href="#notifications" class="bg-white rounded-lg shadow-sm p-5 text-center hover:shadow-lg hover:-translate-y-1 transition-all duration-150 border-l-4 border-pink-500">
                <div class="text-3xl font-bold {{ $unreadCount > 0 ? 'text-red-600' : 'text-gray-800' }}">{{ $unreadCount }}</div>
                <div class="text-sm text-gray-500 mt-1">{{ __('db.Notifications') }}</div>
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            {{-- Left: Module Cards + Progress --}}
            <div class="lg:col-span-2 space-y-6">

                {{-- My Modules --}}
                <div class="bg-white rounded-lg shadow-sm p-6">
                    <h3 class="font-semibold text-gray-700 mb-4">{{ __('db.My Modules') }}</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                        @if (Auth::user()->quran_module_enabled)
                        {{-- Quran Self-Paced --}}
                        <a href="{{ route('courses.index') }}" class="border-2 rounded-lg p-4 hover:shadow-md hover:-translate-y-0.5 transition-all duration-150 {{ $enrollments->count() > 0 ? 'border-green-200 bg-green-50' : 'border-gray-100 hover:border-green-200' }}">
                            <div class="flex justify-between items-start">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-xl {{ $enrollments->count() > 0 ? 'bg-green-500' : 'bg-gray-200' }}">📖</div>
                                <span class="text-xs px-2 py-0.5 rounded-full {{ $enrollments->count() > 0 ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                                    {{ $enrollments->count() > 0 ? __('db.:count enrolled', ['count' => $enrollments->count()]) : __('db.Not enrolled') }}
                                </span>
                            </div>
                            <h4 class="font-medium text-gray-800 mt-2">{{ __('db.Quran Courses') }}</h4>
                            <p class="text-xs text-gray-500">{{ __('db.Self-paced video lessons & quizzes') }}</p>
                        </a>

                        {{-- Quran Live --}}
                        <a href="{{ route('quran-live.my-class') }}" class="border-2 rounded-lg p-4 hover:shadow-md hover:-translate-y-0.5 transition-all duration-150 {{ $liveSubscriptions->count() > 0 ? 'border-teal-200 bg-teal-50' : 'border-gray-100 hover:border-teal-200' }}">
                            <div class="flex justify-between items-start">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-xl" style="background: {{ $liveSubscriptions->count() > 0 ? 'var(--teal)' : '#e5e7eb' }}">🎥</div>
                                <span class="text-xs px-2 py-0.5 rounded-full {{ $liveSubscriptions->count() > 0 ? 'bg-teal-100 text-teal-700' : 'bg-gray-100 text-gray-500' }}">
                                    {{ $liveSubscriptions->count() > 0 ? __('db.Active') : __('db.Not subscribed') }}
                                </span>
                            </div>
                            <h4 class="font-medium text-gray-800 mt-2">{{ __('db.Live Quran Classes') }}</h4>
                            <p class="text-xs text-gray-500">{{ __('db.Online live sessions with teacher') }}</p>
                        </a>
                        @endif

                        @if (Auth::user()->skills_module_enabled)
                        {{-- Digital Skills --}}
                        <a href="{{ route('skills.index') }}" class="border-2 rounded-lg p-4 hover:shadow-md hover:-translate-y-0.5 transition-all duration-150 {{ $skillsEnrollments->count() > 0 ? 'border-teal-200 bg-teal-50' : 'border-gray-100 hover:border-teal-200' }}">
                            <div class="flex justify-between items-start">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-xl {{ $skillsEnrollments->count() > 0 ? 'bg-teal-500' : 'bg-gray-200' }}">💻</div>
                                <span class="text-xs px-2 py-0.5 rounded-full {{ $skillsEnrollments->count() > 0 ? 'bg-teal-100 text-teal-700' : 'bg-gray-100 text-gray-500' }}">
                                    {{ $skillsEnrollments->count() > 0 ? __('db.:count enrolled', ['count' => $skillsEnrollments->count()]) : __('db.Not enrolled') }}
                                </span>
                            </div>
                            <h4 class="font-medium text-gray-800 mt-2">{{ __('db.Digital Skills') }}</h4>
                            <p class="text-xs text-gray-500">{{ __('db.Presented by IZMA, practical job skills') }}</p>
                        </a>
                        @endif

                        @if (Auth::user()->nikah_module_enabled)
                        {{-- Nikah --}}
                        <a href="{{ $nikahProfile ? route('nikah.show') : route('nikah.create') }}" class="border-2 rounded-lg p-4 hover:shadow-md hover:-translate-y-0.5 transition-all duration-150 {{ $nikahProfile ? 'border-pink-200 bg-pink-50' : 'border-gray-100 hover:border-pink-200' }}">
                            <div class="flex justify-between items-start">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-xl {{ $nikahProfile ? 'bg-pink-500' : 'bg-gray-200' }}">💍</div>
                                @if ($nikahProfile)
                                <span class="text-xs px-2 py-0.5 rounded-full
                                            {{ $nikahProfile->verification_status === 'verified' ? 'bg-green-100 text-green-700' :
                                               ($nikahProfile->verification_status === 'rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700') }}">
                                    {{ ucfirst($nikahProfile->verification_status) }}
                                </span>
                                @else
                                <span class="text-xs bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full">{{ __('db.Not created') }}</span>
                                @endif
                            </div>
                            <h4 class="font-medium text-gray-800 mt-2">{{ __('db.Nikah Profile') }}</h4>
                            <p class="text-xs text-gray-500">
                                @if ($nikahProfile)
                                {{ __('db.Payment: :status', ['status' => ucfirst($nikahProfile->payment_status)]) }}
                                @else
                                {{ __('db.Create your profile to find a match') }}
                                @endif
                            </p>
                        </a>
                        @endif

                        @if (Auth::user()->quran_module_enabled || Auth::user()->skills_module_enabled)
                        {{-- Certificates --}}
                        <a href="{{ route('certificate.index') }}" class="border-2 rounded-lg p-4 hover:shadow-md hover:-translate-y-0.5 transition-all duration-150 {{ $certificates->count() > 0 ? 'border-yellow-200 bg-yellow-50' : 'border-gray-100 hover:border-yellow-200' }}">
                            <div class="flex justify-between items-start">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-xl {{ $certificates->count() > 0 ? 'bg-yellow-500' : 'bg-gray-200' }}">🎓</div>
                                <span class="text-xs px-2 py-0.5 rounded-full {{ $certificates->count() > 0 ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-500' }}">
                                    {{ $certificates->count() > 0 ? __('db.:count earned', ['count' => $certificates->count()]) : __('db.None yet') }}
                                </span>
                            </div>
                            <h4 class="font-medium text-gray-800 mt-2">{{ __('db.Certificates') }}</h4>
                            <p class="text-xs text-gray-500">{{ __('db.Earned on course completion') }}</p>
                        </a>
                        @endif

                    </div>
                </div>

                {{-- Sallaamti Wall — a real feed on the dashboard, not just a link out,
                     per the request to merge the Wall into the dashboard timeline. --}}
                <div class="bg-white rounded-lg shadow-sm p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="font-semibold text-gray-700">🤲 {{ __('db.Sallaamti Wall') }}</h3>
                        <a href="{{ route('wall.index') }}" class="text-sm text-teal-600 hover:underline">{{ __('db.View Wall') }} →</a>
                    </div>

                    <form method="POST" action="{{ route('wall.store') }}" class="mb-4">
                        @csrf
                        <textarea name="body" rows="2" maxlength="1000" required
                            placeholder="{{ __('db.What would you like the community to make dua for?') }}"
                            class="w-full border-gray-300 rounded-lg text-sm focus:border-[--teal] focus:ring-[--teal]"></textarea>
                        <div class="mt-2 flex justify-end">
                            <button class="text-white text-sm font-semibold px-4 py-1.5 rounded-lg" style="background: var(--teal)">{{ __('db.Share') }}</button>
                        </div>
                    </form>

                    @php $dashboardWallDuas = \App\Models\DuaRequest::where('status', 'approved')->with(['user', 'reactions', 'savedPosts'])->withCount('allComments as comments_count')->latest()->take(3)->get(); @endphp
                    @forelse ($dashboardWallDuas as $dua)
                    <div class="{{ !$loop->first ? 'mt-3 pt-3 border-t border-gray-100' : '' }}">
                        @include('dua-wall.partials.dua-card', ['dua' => $dua])
                    </div>
                    @empty
                    <p class="text-sm text-gray-400 text-center py-4">{{ __('db.No duas on the wall yet, be the first to share one.') }}</p>
                    @endforelse
                </div>

                {{-- Course Progress — both tracks together, since My Learning
                     itself is shared across Quran and Skills courses. --}}
                @php $allEnrollments = $enrollments->concat($skillsEnrollments); @endphp
                @if ((Auth::user()->quran_module_enabled || Auth::user()->skills_module_enabled) && $allEnrollments->count() > 0)
                <div class="bg-white rounded-lg shadow-sm p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="font-semibold text-gray-700">{{ __('db.My Learning Progress') }}</h3>
                        <a href="{{ route('courses.my-learning') }}" class="text-sm text-teal-600 hover:underline">{{ __('db.View all') }} →</a>
                    </div>
                    <div class="space-y-4">
                        @foreach ($allEnrollments->take(3) as $item)
                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span class="text-gray-700 font-medium">{{ $item['course']->title }}</span>
                                <span class="text-gray-500">{{ $item['progress'] }}%</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-green-500 h-2 rounded-full transition-all" style="width: {{ $item['progress'] }}%"></div>
                            </div>
                            @if ($item['progress'] === 100)
                            <p class="text-xs text-green-600 mt-0.5">✅ {{ __('db.Complete') }} — <a href="{{ route('courses.show', $item['course']) }}" class="underline">{{ __('db.Get Certificate') }}</a></p>
                            @else
                            <p class="text-xs text-gray-400 mt-0.5"><a href="{{ route('courses.show', $item['course']) }}" class="hover:underline">{{ __('db.Continue') }} →</a></p>
                            @endif
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

            </div>

            {{-- Right: Notifications + Quick Links --}}
            <div class="space-y-6">

                @include('components.daily-content-widget')

                {{-- Notifications --}}
                <div id="notifications" class="bg-white rounded-lg shadow-sm p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="font-semibold text-gray-700">{{ __('db.Notifications') }}</h3>
                        @if ($unreadCount > 0)
                        <form method="POST" action="{{ route('notifications.markAllRead') }}">
                            @csrf
                            <button class="text-xs text-gray-400 hover:text-gray-600">{{ __('db.Mark all read') }}</button>
                        </form>
                        @endif
                    </div>
                    <div class="space-y-2">
                        @forelse ($notifications as $notification)
                        <div class="text-sm py-2 border-b last:border-0 {{ $notification->read_at ? 'text-gray-500' : 'text-gray-800 font-medium' }}">
                            <a href="{{ $notification->data['url'] ?? '#' }}" class="block hover:text-teal-600">
                                {{ $notification->data['message'] ?? __('db.Notification') }}
                            </a>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $notification->created_at->diffForHumans() }}</p>
                        </div>
                        @empty
                        <p class="text-sm text-gray-400">{{ __('db.No notifications yet.') }}</p>
                        @endforelse
                    </div>
                </div>

                {{-- Quick Links --}}
                <div class="bg-white rounded-lg shadow-sm p-6">
                    <h3 class="font-semibold text-gray-700 mb-4">{{ __('db.Quick Links') }}</h3>
                    <div class="space-y-1.5">
                        <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">👤</span> {{ __('db.Edit Profile') }}
                        </a>
                        @if (Auth::user()->quran_module_enabled)
                        <a href="{{ route('courses.index') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">📖</span> {{ __('db.Browse Courses') }}
                        </a>
                        <a href="{{ route('quran-live.index') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">🎥</span> {{ __('db.Live Classes') }}
                        </a>
                        <a href="{{ route('quran-live.my-class') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">📡</span> {{ __('db.My Quran Class') }}
                        </a>
                        @endif
                        @if (Auth::user()->skills_module_enabled)
                        <a href="{{ route('skills.index') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">💻</span> {{ __('db.Browse Skills') }}
                        </a>
                        @endif
                        @if (Auth::user()->nikah_module_enabled)
                        <a href="{{ route('nikah.browse') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">💍</span> {{ __('db.Check Profiles') }}
                        </a>
                        <a href="{{ route('nikah.interests') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">💌</span> {{ __('db.My Interests') }}
                        </a>
                        @endif
                        @if (Auth::user()->counseling_module_enabled)
                        <a href="{{ route('counseling.book.start') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">🤝</span> {{ __('db.Get Family Support') }}
                        </a>
                        @endif
                        @if (Auth::user()->quran_module_enabled || Auth::user()->skills_module_enabled)
                        <a href="{{ route('certificate.index') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">🎓</span> {{ __('db.My Certificates') }}
                        </a>
                        @endif
                        <a href="{{ route('volunteer.create') }}" class="flex items-center gap-3 text-sm font-medium text-gray-600 hover:text-[--teal-dark] hover:bg-[--teal-light] rounded-lg px-2 py-2 -mx-2 transition-colors duration-150">
                            <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-base">🤝</span> {{ __('db.Volunteer') }}
                        </a>
                        <a href="{{ route('donate.create') }}" class="flex items-center gap-3 text-sm font-semibold text-white bg-[--gold] hover:bg-[#9a7b25] rounded-lg px-3 py-2.5 mt-2 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all duration-150">
                            <span class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center text-base">💝</span> {{ __('db.Donate') }}
                        </a>
                    </div>
                </div>

            </div>
        </div>

        </div>
        </div>
        </div>
    </div>
</x-app-layout>