{{-- resources/views/components/admin-layout.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ ($isRtl ?? false) ? 'rtl' : 'ltr' }}" translate="no">

<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} — Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Trix rich text editor --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/trix@2/dist/trix.css">
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/trix@2/dist/trix.umd.min.js"></script>
    <style>
        trix-toolbar .trix-button-row {
            flex-wrap: wrap;
        }

        trix-toolbar .trix-button {
            border-color: #d1d5db;
        }

        trix-toolbar .trix-button.trix-active {
            background: #0d6b6b;
            color: #fff;
        }

        trix-editor {
            border: 1px solid #d1d5db;
            border-radius: 0 0 0.375rem 0.375rem;
            min-height: 10rem;
            padding: 0.75rem;
        }

        /* Mobile first (owner, 7 Dec 2026): wide tables scroll sideways inside
           the page instead of pushing it wider; big page paddings shrink. */
        @media (max-width: 767px) {
            main table { display: block; max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
            main .py-12 { padding-top: 0.75rem; padding-bottom: 0.75rem; }
            main .p-8 { padding: 1rem; }
            main .p-6 { padding: 1rem; }
            main h2.text-xl { font-size: 1rem; }
            trix-toolbar .trix-button-group { margin-bottom: 4px; }
        }
        trix-toolbar {
            border: 1px solid #d1d5db;
            border-bottom: none;
            border-radius: 0.375rem 0.375rem 0 0;
            background: #f9fafb;
            padding: 0.375rem;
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
            class="fixed inset-y-0 left-0 z-30 w-64 bg-teal-900 text-white flex flex-col transform -translate-x-full transition-transform duration-200 ease-in-out
                   lg:static lg:translate-x-0"
            :class="{ '-translate-x-full': !sidebarOpen, 'translate-x-0': sidebarOpen }">

            {{-- Logo --}}
            <div class="flex items-center gap-3 px-5 py-5 border-b border-teal-700">
                @if (file_exists(public_path('images/sallaamti-logo.png')))
                <img src="{{ asset('images/sallaamti-logo.png') }}" class="w-8 h-8 object-contain">
                @else
                <div class="w-8 h-8 bg-teal-600 rounded-full flex items-center justify-center text-xs font-bold">S</div>
                @endif
                <div>
                    <p class="font-bold text-white leading-none">Sallaamti</p>
                    <p class="text-teal-400 text-xs">Admin Panel</p>
                </div>
            </div>

            {{-- Navigation --}}
            <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-0.5 text-sm">

                @role('admin')
                {{-- One search for the whole admin (audit G1, 25 Dec 2026) --}}
                <form method="GET" action="{{ route('admin.search') }}" class="mb-3">
                    <input type="search" name="q" value="{{ request()->routeIs('admin.search') ? request('q') : '' }}" placeholder="🔎 Name, phone, #profile, L lead"
                        class="w-full rounded-lg border-0 bg-teal-800 text-white placeholder-teal-300 text-sm px-3 py-2.5 focus:ring-2 focus:ring-teal-400">
                </form>
                {{-- Dashboard --}}
                <a href="{{ route('admin.dashboard') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.dashboard') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🏠</span> Dashboard
                </a>
                <a href="{{ route('admin.engagement') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.engagement') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📈</span> Engagement
                </a>
                <a href="{{ route('admin.badges.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.badges.*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🎖️</span> Badges
                </a>

                {{-- Divider --}}
                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">Users</p>

                <a href="{{ route('admin.users.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.users.index') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">👥</span> All Users
                </a>
                <a href="{{ route('admin.users.roles') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.users.roles') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🎭</span> Roles Overview
                </a>
                <a href="{{ route('admin.bulk-messages.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.bulk-messages*') || request()->routeIs('admin.users.broadcast') || request()->routeIs('admin.subscribers.broadcast') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📢</span> Bulk Messages
                </a>

                {{-- Nikah --}}
                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">Nikah</p>

                <a href="{{ route('admin.leads.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.leads*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">📞</span> Leads</span>
                    <span class="flex items-center gap-1">
                        @php $followUpsDue = \App\Support\AdminBadges::count('followUpsDue', fn () => \App\Models\Lead::whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', \App\Models\Lead::NO_FOLLOW_UP_STATUSES)->count()); @endphp
                        @if ($followUpsDue > 0)
                        <span class="bg-red-400 text-red-900 text-xs font-bold px-1.5 py-0.5 rounded-full" title="Calls due today: leads whose next follow-up date is today or earlier, any status (not the 'Follow-up' status count)">{{ $followUpsDue }}</span>
                        @endif
                        @php $pendingPackagePayments = \App\Support\AdminBadges::count('pendingPackagePayments', fn () => \App\Models\Lead::where('package_payment_status', 'submitted')->count()); @endphp
                        @if ($pendingPackagePayments > 0)
                        <span class="bg-purple-400 text-purple-900 text-xs font-bold px-1.5 py-0.5 rounded-full" title="Package payments awaiting review">💵{{ $pendingPackagePayments }}</span>
                        @endif
                    </span>
                </a>
                @php $pendingCloseRequests = \App\Support\AdminBadges::count('pendingCloseRequests', fn () => \App\Models\LeadCloseRequest::pending()->count() + (int) rescue(fn () => \App\Models\LeadReopenRequest::pending()->count(), 0, false)); @endphp
                <a href="{{ route('admin.leads.close-requests.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.leads.close-requests*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🔒</span> Close Requests</span>
                    @if ($pendingCloseRequests > 0)
                    <span class="bg-amber-400 text-amber-900 text-xs font-bold px-1.5 py-0.5 rounded-full" title="Counselors waiting for approval to close or reopen a lead">{{ $pendingCloseRequests }}</span>
                    @endif
                </a>
                @php $noWhatsappWaiting = \App\Support\AdminBadges::count('noWhatsappWaiting', fn () => \App\Support\NoWhatsappQueue::waitingCount()); @endphp
                <a href="{{ route('admin.leads.no-whatsapp.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.leads.no-whatsapp*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">📵</span> No WhatsApp Queue</span>
                    @if ($noWhatsappWaiting > 0)
                    <span class="text-xs font-bold px-1.5 py-0.5 rounded-full" style="background:#f0abfc;color:#701a75" title="Closed No WhatsApp leads nobody has: give them to a CR / NC to call">{{ $noWhatsappWaiting }}</span>
                    @endif
                </a>
                @php $pendingCounselorChanges =\App\Support\AdminBadges::count('pendingCounselorChanges', fn () => \App\Models\CounselorChangeRequest::pending()->count()); @endphp
                <a href="{{ route('admin.leads.counselor-changes.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.leads.counselor-changes*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🔁</span> Counselor Changes</span>
                    @if ($pendingCounselorChanges > 0)
                    <span class="bg-amber-400 text-amber-900 text-xs font-bold px-1.5 py-0.5 rounded-full" title="Members waiting for approval to change counselor">{{ $pendingCounselorChanges }}</span>
                    @endif
                </a>
                @if (auth()->user()->hasRole('admin'))
                <a href="{{ route('admin.nc-attendance.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nc-attendance*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🕒</span> NC Attendance
                </a>
                @endif
                <a href="{{ route('admin.nikah.profiles') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah.profiles') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🗂️</span> All Profiles
                </a>
                <a href="{{ route('admin.nikah.payments') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah.payments*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">💳</span> Payments</span>
                    @php $pendingPayments = \App\Support\AdminBadges::count('pendingPayments', fn () => \App\Models\NikahProfile::where('payment_status','submitted')->count()); @endphp
                    @if ($pendingPayments > 0)
                    <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingPayments }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.nikah.verifications') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah.verifications*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">✅</span> Verifications</span>
                    @php $pendingVerif = \App\Support\AdminBadges::count('pendingVerif', fn () => \App\Models\NikahProfile::where('payment_status','confirmed')->where('verification_status','pending')->count()); @endphp
                    @if ($pendingVerif > 0)
                    <span class="bg-pink-400 text-pink-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingVerif }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.nikah.reports') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah.reports*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🚩</span> Reports</span>
                    @php $pendingReports = \App\Support\AdminBadges::count('pendingReports', fn () => \App\Models\NikahReport::where('status','pending')->count()); @endphp
                    @if ($pendingReports > 0)
                    <span class="bg-red-400 text-red-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingReports }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.nikah.interest-reports') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah.interest-reports*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🙅</span> Interest Reports</span>
                    @php $pausedSenders = \App\Support\AdminBadges::count('pausedInterestSenders', fn () => rescue(fn () => \App\Models\NikahProfile::where('interest_blocked_until', '>', now())->count(), 0, false)); @endphp
                    @if ($pausedSenders > 0)
                    <span class="bg-red-400 text-red-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pausedSenders }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.nikah.contact-requests') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah.contact-requests*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🤝</span> Matchmaker Requests</span>
                    @php $pendingContactRequests = \App\Support\AdminBadges::count('pendingContactRequests', fn () => \App\Models\NikahContactRequest::where('status','pending')->count()); @endphp
                    @if ($pendingContactRequests > 0)
                    <span class="bg-orange-400 text-orange-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingContactRequests }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.nikah-packages.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah-packages*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">💳</span> Nikah Packages
                </a>
                <a href="{{ route('admin.matchmaker-applications.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.matchmaker-applications*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">💍</span> Nikah Counselors</span>
                    @php $pendingCounselors = \App\Support\AdminBadges::count('pendingCounselors', fn () => \App\Models\MatchmakerApplication::where('status', 'applied')->count()); @endphp
                    @if ($pendingCounselors > 0)
                    <span class="bg-blue-400 text-blue-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingCounselors }}</span>
                    @endif
                </a>
                @can('probation-batches.manage')
                <a href="{{ route('admin.proposal-batches.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.proposal-batches*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">📋</span> Batches Awaiting Approval</span>
                    @php $pendingBatches = \App\Support\AdminBadges::count('pendingBatches', fn () => \App\Models\ProposalBatch::where('status', 'pending_approval')->count()); @endphp
                    @if ($pendingBatches > 0)
                    <span class="bg-blue-400 text-blue-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingBatches }}</span>
                    @endif
                </a>
                @endcan
                <a href="{{ route('admin.commissions.ledger') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.commissions.*') && !request()->routeIs('admin.commissions.rules*') && !request()->routeIs('admin.commissions.withdrawals*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">💰</span> Commission Ledger</span>
                </a>
                <a href="{{ route('admin.commissions.withdrawals') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.commissions.withdrawals*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">💸</span> Withdrawals</span>
                    @php $waitingWithdrawals = \App\Support\AdminBadges::count('waitingWithdrawals', fn () => rescue(fn () => \App\Models\CommissionWithdrawal::where('status', 'requested')->count(), 0, false)); @endphp
                    @if ($waitingWithdrawals > 0)
                    <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $waitingWithdrawals }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.commissions.rules') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.commissions.rules*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">⚙️</span> Commission Rules
                </a>
                <a href="{{ route('admin.nikah-counselor-training') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.nikah-counselor-training') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📘</span> Counselor Training
                </a>

                {{-- Quran --}}
                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">Quran Learning</p>
                <a href="{{ route('admin.quran-admissions.index') }}" class="flex items-center gap-3 px-3 py-2 rounded-lg transition">📋 Quran Admissions</a>
                <a href="{{ route('admin.courses.index', ['track' => 'quran']) }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.courses*') && request('track') !== 'skills' ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📖</span> Courses
                </a>
                <a href="{{ route('admin.quran-live-courses.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.quran-live*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🎥</span> Live Classes</span>
                    @php $pendingLiveSubs = \App\Support\AdminBadges::count('pendingLiveSubs', fn () => \App\Models\QuranSubscription::where('payment_status','submitted')->count()); @endphp
                    @if ($pendingLiveSubs > 0)
                    <span class="bg-purple-400 text-purple-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingLiveSubs }}</span>
                    @endif
                </a>

                {{-- Digital Skills (presented by IZMA) --}}
                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">Digital Skills</p>
                <a href="{{ route('admin.courses.index', ['track' => 'skills']) }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.courses*') && request('track') === 'skills' ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">💻</span> Courses
                </a>

                {{-- Community --}}
                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">Community</p>

                <a href="{{ route('admin.wall.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.wall*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🤲</span> Sallaamti Wall</span>
                    @php $pendingDuas = \App\Support\AdminBadges::count('pendingWall', fn () => \App\Models\DuaRequest::where('status','pending')->count() + \App\Models\Comment::where('status','pending')->count() + \App\Support\WallModeration::openReportsCount()); @endphp
                    @if ($pendingDuas > 0)
                    <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingDuas }}</span>
                    @endif
                </a>

                <a href="{{ route('admin.volunteers.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.volunteers*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🤝</span> Volunteers</span>
                    @php $pendingVols = \App\Support\AdminBadges::count('pendingVols', fn () => \App\Models\VolunteerApplication::where('status','pending')->count()); @endphp
                    @if ($pendingVols > 0)
                    <span class="bg-blue-400 text-blue-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingVols }}</span>
                    @endif
                </a>

                <a href="{{ route('admin.posts.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.posts*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">📝</span> Public Posts</span>
                    @php $pendingPosts = \App\Support\AdminBadges::count('pendingPosts', fn () => \App\Models\Post::where('status','pending')->count()); @endphp
                    @if ($pendingPosts > 0)
                    <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingPosts }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.support-messages.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.support-messages*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">💬</span> Member Messages</span>
                    @php $unreadSupportMessages = \App\Support\AdminBadges::count('unreadSupportMessages', fn () => \App\Models\AdminMessage::whereColumn('sender_id', 'user_id')->where('is_read', false)->count()); @endphp
                    @if ($unreadSupportMessages > 0)
                    <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $unreadSupportMessages }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.questions.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.questions*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">❓</span> Member Q&amp;A</span>
                    @php $pendingQuestions = \App\Support\AdminBadges::count('pendingQuestions', fn () => \App\Models\Question::where('status','pending')->count()); @endphp
                    @if ($pendingQuestions > 0)
                    <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingQuestions }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.transparency.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.transparency.*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🧾</span> Funds &amp; Expenses
                </a>
                <a href="{{ route('admin.donations.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.donations*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">💰</span> Donations</span>
                    @php $pendingDonations = \App\Support\AdminBadges::count('pendingDonations', fn () => \App\Models\Donation::where('payment_status', 'submitted')->count()); @endphp
                    @if ($pendingDonations > 0)
                    <span class="bg-green-400 text-green-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingDonations }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.subscribers.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.subscribers*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📧</span> Newsletter
                </a>

                {{-- Family Support --}}
                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">Family Support</p>
                <a href="{{ route('admin.counseling-bookings.index') }}"
                    class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.counseling-bookings*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="flex items-center gap-3"><span class="text-base">🗓️</span> Counseling Bookings</span>
                    @php $pendingBookings = \App\Support\AdminBadges::count('pendingBookings', fn () => \App\Models\CounselingBooking::where('status', 'requested')->count()); @endphp
                    @if ($pendingBookings > 0)
                    <span class="bg-yellow-400 text-yellow-900 text-xs font-bold px-1.5 py-0.5 rounded-full">{{ $pendingBookings }}</span>
                    @endif
                </a>

                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">FrontEnd</p>
                <a href="{{ route('admin.banners.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.banners*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🖼️</span> Banners
                </a>
                <a href="{{ route('admin.testimonials.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.testimonials*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">💬</span> Testimonials
                </a>
                <a href="{{ route('admin.faqs.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.faqs*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">❓</span> FAQs
                </a>
                <a href="{{ route('admin.blog-posts.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.blog-posts*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📝</span> Blog Posts
                </a>
                <a href="{{ route('admin.library.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.library*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📚</span> Library
                </a>
                <a href="{{ route('admin.team-members.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.team-members*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🧑‍🤝‍🧑</span> Team
                </a>
                <a href="{{ route('admin.daily-content.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.daily-content*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🕌</span> Daily Ayah / Hadith
                </a>
                <a href="{{ route('admin.challenges.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.challenges*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🏆</span> Trends &amp; Challenges
                </a>
                @php
                    $communityPostsIndexActive = request()->routeIs('admin.community-posts.*')
                        && !request()->routeIs('admin.community-posts.bulk-upload')
                        && !request()->routeIs('admin.community-posts.bulk-store')
                        && !request()->routeIs('admin.community-posts.queue*');
                @endphp
                <a href="{{ route('admin.community-posts.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ $communityPostsIndexActive ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📣</span> Community Posts
                </a>
                <a href="{{ route('admin.community-posts.bulk-upload') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.community-posts.bulk-upload') || request()->routeIs('admin.community-posts.bulk-store') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📤</span> Community Posts — Bulk Upload
                </a>
                <a href="{{ route('admin.community-posts.queue') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.community-posts.queue*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🗓️</span> Community Posts — Queue
                </a>
                <a href="{{ route('admin.certificates.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.certificates*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🎓</span> Certificates
                </a>
                <a href="{{ route('admin.course-fees.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.course-fees*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">💳</span> Certificate Fees
                    @php
                        $pendingFees = \Illuminate\Support\Facades\Schema::hasTable('course_fee_payments') ? \App\Models\CourseFeePayment::where('status', 'submitted')->count() : 0;
                    @endphp
                    @if ($pendingFees)<span class="ms-auto text-xs bg-amber-400 text-teal-900 font-bold rounded-full px-2">{{ $pendingFees }}</span>@endif
                </a>
                {{-- Settings --}}
                <p class="text-teal-500 text-xs uppercase tracking-widest px-3 pt-4 pb-1">System</p>

                <a href="{{ route('admin.settings.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.settings*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">⚙️</span> Settings
                </a>
                <a href="{{ route('admin.integrations.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                        {{ request()->routeIs('admin.integrations*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🔗</span> Integrations
                </a>
                <a href="{{ route('guide.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('guide.*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📘</span> User Guide
                </a>
                <a href="{{ route('admin.maintenance.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.maintenance*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🛠️</span> Maintenance
                </a>
                <a href="{{ route('admin.api-console.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.api-console*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🧪</span> API Console
                </a>
                <a href="{{ route('admin.languages.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.languages*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🌐</span> Languages
                </a>
                <a href="{{ route('admin.translations.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.translations*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">🈺</span> Translations
                </a>
                @else
                {{-- Staff who are not admin: one link per area they hold a permission for
                     (audit 25 Dec 2026: they used to see only Blog/Library, never their own work). --}}
                @php
                    $staffLinks = [
                        ['leads', 'admin.leads.index', 'admin.leads*', '📞', 'Leads'],
                        ['nikah', 'admin.nikah.verifications', 'admin.nikah*', '✅', 'Nikah Verifications'],
                        ['matchmaker-applications', 'admin.matchmaker-applications.index', 'admin.matchmaker-applications*', '💍', 'Nikah Counselors'],
                        ['probation-batches', 'admin.proposal-batches.index', 'admin.proposal-batches*', '📋', 'Batches Awaiting Approval'],
                        ['commissions', 'admin.commissions.ledger', 'admin.commissions*', '💰', 'Commission Ledger'],
                        ['community-posts', 'admin.community-posts.index', 'admin.community-posts*', '📣', 'Community Posts'],
                        ['posts', 'admin.posts.index', 'admin.posts*', '📝', 'Public Posts'],
                        ['wall', 'admin.wall.index', 'admin.wall*', '🤲', 'Sallaamti Wall'],
                        ['challenges', 'admin.challenges.index', 'admin.challenges*', '🏆', 'Trends & Challenges'],
                        ['questions', 'admin.questions.index', 'admin.questions*', '❓', 'Member Q&A'],
                        ['counseling', 'admin.counseling-bookings.index', 'admin.counseling-bookings*', '💑', 'Counseling Bookings'],
                        ['donations', 'admin.donations.index', 'admin.donations*', '💝', 'Donations'],
                        ['volunteers', 'admin.volunteers.index', 'admin.volunteers*', '🤝', 'Volunteers'],
                    ];
                @endphp
                @foreach ($staffLinks as [$res, $route, $active, $icon, $label])
                    @if (auth()->user()->can($res . '.view') || auth()->user()->can($res . '.manage'))
                    <a href="{{ route($route) }}"
                        class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                              {{ request()->routeIs($active) ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                        <span class="text-base">{{ $icon }}</span> {{ $label }}
                    </a>
                    @endif
                @endforeach
                @hasanyrole(['manager', 'blogger'])
                <a href="{{ route('admin.blog-posts.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.blog-posts*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📝</span> Blog Posts
                </a>
                <a href="{{ route('admin.library.index') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg transition
                          {{ request()->routeIs('admin.library*') ? 'bg-teal-700 text-white' : 'text-teal-100 hover:bg-teal-800' }}">
                    <span class="text-base">📚</span> Library
                </a>
                @endhasanyrole
                @endrole
            </nav>

            {{-- Bottom: Back to site --}}
            <div class="px-3 py-4 border-t border-teal-700 space-y-1">
                <a href="{{ route('dashboard') }}"
                    class="flex items-center gap-3 px-3 py-2 rounded-lg text-teal-300 hover:bg-teal-800 text-sm transition">
                    <span class="text-base">↩️</span> Back to Site
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-teal-300 hover:bg-teal-800 text-sm transition text-left">
                        <span class="text-base">🚪</span> Logout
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
                    <div class="min-w-0 truncate">{{ $header }}</div>
                    @endisset
                </div>

                {{-- Admin info --}}
                <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                    <x-language-switcher />
                    <span class="text-xs text-gray-400 hidden sm:block">{{ now()->format('d M Y') }}</span>
                    <img src="{{ Auth::user()->avatarUrl() }}" class="w-8 h-8 rounded-full object-cover">
                    <span class="text-sm text-gray-700 hidden sm:block">{{ Auth::user()->name }}</span>
                </div>
            </header>

            {{-- Scrollable page content --}}
            <main class="flex-1 overflow-y-auto p-3 sm:p-6 pb-24 md:pb-6">
                @if (isset($errors) && $errors->any())
                <div class="mb-6">
                    <x-alert type="error">
                        <strong>Please fix the following before saving:</strong>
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

    {{-- Phone bottom bar for the admin (audit G3, 25 Dec 2026): the 4 places used most. --}}
    @role('admin')
    @php
        $bb = [
            ['admin.dashboard', 'admin.dashboard', '📌', 'Aaj ka kaam'],
            ['admin.leads.index', 'admin.leads.*', '📞', 'Leads'],
            ['admin.nikah.profiles', 'admin.nikah.*', '💍', 'Profiles'],
            ['admin.users.index', 'admin.users.*', '👥', 'Users'],
        ];
    @endphp
    <nav class="md:hidden fixed bottom-0 inset-x-0 z-20 bg-white border-t border-gray-200 grid grid-cols-4 shadow-[0_-2px_8px_rgba(0,0,0,0.06)]">
        @foreach ($bb as [$r, $active, $icon, $label])
            <a href="{{ route($r) }}" class="flex flex-col items-center justify-center py-2 min-h-[56px] text-[11px] font-semibold {{ request()->routeIs($active) ? 'text-teal-700' : 'text-gray-500' }}">
                <span class="text-xl leading-none">{{ $icon }}</span>{{ $label }}
            </a>
        @endforeach
    </nav>
    @endrole

    {{-- Trix inline image upload --}}
    <script>
        document.addEventListener("trix-attachment-add", function(event) {
            const attachment = event.attachment;
            if (!attachment.file) return;

            const formData = new FormData();
            formData.append("image", attachment.file);

            fetch("{{ route('admin.editor-images.store') }}", {
                    method: "POST",
                    headers: {
                        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: formData,
                })
                .then(res => res.json())
                .then(data => {
                    attachment.setAttributes({ url: data.url, href: data.url });
                })
                .catch(() => {
                    attachment.remove();
                });
        });
    </script>

</body>

</html>