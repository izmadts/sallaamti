{{-- resources/views/admin/dashboard.blade.php --}}
<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2">
            <h2 class="font-semibold text-lg text-gray-800">Dashboard</h2>
            <span class="text-gray-300">›</span>
            <span class="text-sm text-gray-500">Overview</span>
        </div>
    </x-slot>

    <div class="space-y-6 max-w-7xl">

        {{-- ===== AAJ KA KAAM (audit D1/D2, 25 Dec 2026): every queue that waits on the office ===== --}}
        @php
            $tones = ['blue' => 'border-blue-500 bg-blue-50 text-blue-800', 'red' => 'border-red-500 bg-red-50 text-red-800', 'amber' => 'border-amber-500 bg-amber-50 text-amber-800', 'gray' => 'border-gray-400 bg-gray-50 text-gray-800', 'green' => 'border-green-500 bg-green-50 text-green-800', 'purple' => 'border-purple-500 bg-purple-50 text-purple-800', 'teal' => 'border-teal-500 bg-teal-50 text-teal-800', 'pink' => 'border-pink-500 bg-pink-50 text-pink-800'];
            $waiting = collect($inbox)->where('count', '>', 0);
            $clear = collect($inbox)->where('count', 0);
        @endphp
        <section>
            <div class="flex items-center justify-between mb-2">
                <p class="text-sm font-bold text-gray-700">📌 Aaj ka kaam <span class="font-normal text-gray-400">(tap to open)</span></p>
                <span class="text-xs text-gray-400">{{ now()->format('d M, h:i A') }}</span>
            </div>
            @if ($waiting->isEmpty())
                <p class="bg-green-50 text-green-800 rounded-xl p-4 text-sm">✅ Sab kaam mukammal. Nothing is waiting.</p>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2">
                    @foreach ($waiting as $item)
                        <a href="{{ $item['url'] }}" class="flex items-center gap-3 rounded-xl border-l-4 px-4 py-3 shadow-sm hover:-translate-y-0.5 hover:shadow transition {{ $tones[$item['tone']] ?? $tones['gray'] }}">
                            <span class="text-xl">{{ $item['icon'] }}</span>
                            <span class="flex-1 text-sm font-semibold">{{ $item['label'] }}</span>
                            <span class="text-2xl font-bold">{{ number_format($item['count']) }}</span>
                            <span class="text-gray-400">›</span>
                        </a>
                    @endforeach
                </div>
            @endif
            @if ($clear->isNotEmpty())
                <p class="text-xs text-gray-400 mt-2">✓ Clear: {{ $clear->pluck('label')->implode(' · ') }}</p>
            @endif
        </section>

        @role('admin')
        {{-- ===== THIS WEEK ===== --}}
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Last 7 days</p>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                @foreach ($week as $w)
                    <div class="bg-white rounded-xl shadow-sm p-4">
                        <p class="text-2xl font-bold text-teal-700">{{ number_format($w['value']) }}</p>
                        <p class="text-xs text-gray-500">{{ $w['label'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <details class="group">
            <summary class="cursor-pointer select-none text-sm font-semibold text-gray-600 bg-white rounded-xl shadow-sm px-4 py-3 hover:bg-gray-50">📊 All numbers (users, courses, live classes, donations, volunteers…) <span class="text-gray-400 group-open:hidden">› open</span></summary>
            <div class="space-y-6 mt-4">

        {{-- ===== USERS ===== --}}
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Users</p>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat
                    :href="route('admin.users.index')"
                    value="{{ $stats['total_users'] }}"
                    label="Total Users"
                    color="indigo"
                    icon="👥" />
                <x-admin-stat
                    :href="route('admin.users.index')"
                    value="{{ $stats['new_users_this_month'] }}"
                    label="New This Month"
                    color="indigo"
                    icon="🆕" />
            </div>
        </section>

        {{-- ===== NIKAH ===== --}}
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Nikah Matchmaking</p>
            <div class="grid grid-cols-2 xl:grid-cols-5 gap-3">
                <x-admin-stat
                    :href="route('admin.nikah.payments')"
                    value="{{ $stats['pending_nikah_payments'] }}"
                    label="Pending Payments"
                    color="yellow"
                    icon="💳"
                    :badge="$stats['pending_nikah_payments'] > 0" />
                <x-admin-stat
                    :href="route('admin.leads.index', ['payment_status' => 'submitted'])"
                    value="{{ $stats['pending_package_payments'] }}"
                    label="Pending Package Payments"
                    color="purple"
                    icon="💵"
                    :badge="$stats['pending_package_payments'] > 0" />
                <x-admin-stat
                    :href="route('admin.nikah.verifications')"
                    value="{{ $stats['pending_nikah_verification'] }}"
                    label="Pending Verifications"
                    color="pink"
                    icon="✅"
                    :badge="$stats['pending_nikah_verification'] > 0" />
                <x-admin-stat
                    :href="route('admin.nikah.verifications')"
                    value="{{ $stats['total_nikah_profiles'] }}"
                    label="Total Profiles"
                    color="gray"
                    icon="💍" />
                <x-admin-stat
                    :href="route('admin.nikah.verifications')"
                    value="{{ $stats['verified_nikah_profiles'] }}"
                    label="Verified Profiles"
                    color="green"
                    icon="🔒" />
            </div>
            {{-- Reports alert --}}
            @if ($stats['pending_nikah_reports'] > 0)
            <div class="mt-2">
                <a href="{{ route('admin.nikah.reports') }}"
                    class="inline-flex items-center gap-2 text-sm bg-red-50 border border-red-200 text-red-700 px-3 py-1.5 rounded hover:bg-red-100">
                    ⚑ {{ $stats['pending_nikah_reports'] }} pending report(s) need review
                </a>
            </div>
            @endif
        </section>

        {{-- ===== EVERY PROJECT AT A GLANCE (owner, 29 Dec 2026) ===== --}}
        <section class="space-y-5">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest">All projects at a glance</p>
            @foreach (array_keys(\App\Support\ProjectStats::PROJECTS) as $project)
                <x-admin.project-stats :project="$project" />
            @endforeach
        </section>

        {{-- ===== QURAN SELF-PACED COURSES ===== --}}
        <section>
            <div class="flex justify-between items-center mb-2">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest">Quran Self-Paced Courses</p>
                <a href="{{ route('admin.courses.create') }}"
                    class="text-xs bg-gray-700 text-white px-2.5 py-1 rounded hover:bg-gray-600">
                    + Add Course
                </a>
            </div>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'quran'])"
                    value="{{ $stats['total_courses'] }}"
                    label="Total Courses"
                    color="green"
                    icon="📖" />
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'quran'])"
                    value="{{ $stats['published_courses'] }}"
                    label="Published"
                    color="teal"
                    icon="📢" />
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'quran'])"
                    value="{{ $stats['total_enrollments'] }}"
                    label="Enrollments"
                    color="teal"
                    icon="🎓" />
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'quran'])"
                    value="{{ $stats['total_certificates'] }}"
                    label="Certificates Issued"
                    color="teal"
                    icon="🏅" />
            </div>
        </section>

        {{-- ===== DIGITAL SKILLS (presented by IZMA) ===== --}}
        <section>
            <div class="flex justify-between items-center mb-2">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest">Digital Skills</p>
                <a href="{{ route('admin.courses.create') }}"
                    class="text-xs bg-gray-700 text-white px-2.5 py-1 rounded hover:bg-gray-600">
                    + Add Course
                </a>
            </div>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'skills'])"
                    value="{{ $stats['total_skills_courses'] }}"
                    label="Total Courses"
                    color="green"
                    icon="💻" />
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'skills'])"
                    value="{{ $stats['published_skills_courses'] }}"
                    label="Published"
                    color="teal"
                    icon="📢" />
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'skills'])"
                    value="{{ $stats['total_skills_enrollments'] }}"
                    label="Enrollments"
                    color="teal"
                    icon="🎓" />
                <x-admin-stat
                    :href="route('admin.courses.index', ['track' => 'skills'])"
                    value="{{ $stats['total_skills_certificates'] }}"
                    label="Certificates Issued"
                    color="teal"
                    icon="🏅" />
            </div>
        </section>

        {{-- ===== QURAN LIVE CLASSES ===== --}}
        <section>
            <div class="flex justify-between items-center mb-2">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest">Quran Live Classes</p>
                <div class="flex gap-2">
                    <a href="{{ route('admin.quran-admissions.index') }}"
                        class="text-xs bg-yellow-500 text-white px-2.5 py-1 rounded hover:bg-yellow-600">
                        📥 Admissions
                        @if ($stats['pending_admissions'] > 0)
                        <span class="ml-1 bg-white text-yellow-600 text-xs font-bold px-1.5 rounded-full">{{ $stats['pending_admissions'] }}</span>
                        @endif
                    </a>
                    <a href="{{ route('admin.quran-live-courses.create') }}"
                        class="text-xs bg-gray-700 text-white px-2.5 py-1 rounded hover:bg-gray-600">
                        + Add Level
                    </a>
                </div>
            </div>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat
                    :href="route('admin.quran-live-courses.index')"
                    value="{{ $stats['total_live_courses'] }}"
                    label="Course Levels"
                    color="purple"
                    icon="🎥" />
                <x-admin-stat
                    :href="route('admin.quran-live-courses.index')"
                    value="{{ $stats['total_class_groups'] }}"
                    label="Class Groups"
                    color="violet"
                    icon="👥" />
                <x-admin-stat
                    :href="route('admin.quran-live-courses.index')"
                    value="{{ $stats['total_live_students'] }}"
                    label="Active Students"
                    color="purple"
                    icon="🧑‍🎓" />
                <x-admin-stat
                    :href="route('admin.quran-admissions.index')"
                    value="{{ $stats['pending_admissions'] }}"
                    label="Pending Admissions"
                    color="yellow"
                    icon="📋"
                    :badge="$stats['pending_admissions'] > 0" />
            </div>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 mt-3">
                <x-admin-stat
                    :href="route('admin.quran-live-courses.index')"
                    value="{{ $stats['total_admissions'] }}"
                    label="Total Admissions"
                    color="gray"
                    icon="📝" />
                <x-admin-stat
                    :href="route('admin.quran-live-courses.index')"
                    value="{{ $stats['pending_live_subscriptions'] }}"
                    label="Pending Payments"
                    color="red"
                    icon="💳"
                    :badge="$stats['pending_live_subscriptions'] > 0" />
                <x-admin-stat
                    :href="route('admin.quran-live-courses.index')"
                    value="{{ $stats['published_live_courses'] }}"
                    label="Published Levels"
                    color="green"
                    icon="📢" />
                <x-admin-stat
                    :href="route('admin.quran-live-courses.index')"
                    value="{{ $stats['active_class_groups'] }}"
                    label="Active Groups"
                    color="teal"
                    icon="✅" />
            </div>
        </section>
        {{-- Family Support (Counseling Bookings) --}}
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Family Support</p>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat :href="route('admin.counseling-bookings.index', ['status' => 'requested'])"
                    value="{{ $stats['counseling_requested'] }}"
                    label="Requested"
                    color="yellow" icon="🗓️"
                    :badge="$stats['counseling_requested'] > 0" />
                <x-admin-stat :href="route('admin.counseling-bookings.index', ['status' => 'confirmed'])"
                    value="{{ $stats['counseling_confirmed'] }}"
                    label="Confirmed"
                    color="purple" icon="💬"
                    :badge="$stats['counseling_confirmed'] > 0" />
                <x-admin-stat :href="route('admin.counseling-bookings.index', ['status' => 'completed'])"
                    value="{{ $stats['counseling_completed'] }}"
                    label="Completed"
                    color="green" icon="✅"
                    :badge="$stats['counseling_completed'] > 0" />
                <x-admin-stat :href="route('admin.counseling-bookings.index', ['status' => 'cancelled'])"
                    value="{{ $stats['counseling_cancelled'] }}"
                    label="Cancelled / No-Show"
                    color="gray" icon="🔒"
                    :badge="$stats['counseling_cancelled'] > 0" />
            </div>
        </section>
        {{-- ===== DONATIONS & NEWSLETTER ===== --}}
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Donations & Newsletter</p>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat
                    :href="route('admin.donations.index')"
                    value="{{ $stats['total_donations'] }}"
                    label="Total Donations"
                    color="emerald"
                    icon="💰" />
                <x-admin-stat
                    :href="route('admin.donations.index')"
                    value="{{ $stats['pending_donations'] }}"
                    label="Pending Donations"
                    color="yellow"
                    icon="⏳"
                    :badge="$stats['pending_donations'] > 0" />
                <x-admin-stat
                    :href="route('admin.subscribers.index')"
                    value="{{ $stats['total_subscribers'] }}"
                    label="Subscribers"
                    color="sky"
                    icon="📧" />
            </div>
        </section>

        {{-- ===== VOLUNTEERS ===== --}}
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Volunteers</p>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat
                    :href="route('admin.volunteers.index')"
                    value="{{ $stats['pending_volunteers'] }}"
                    label="Pending Applications"
                    color="blue"
                    icon="🤝"
                    :badge="$stats['pending_volunteers'] > 0" />
                <x-admin-stat
                    :href="route('admin.volunteers.index')"
                    value="{{ $stats['total_volunteers'] }}"
                    label="Approved Volunteers"
                    color="blue"
                    icon="⭐" />
            </div>
        </section>

        {{-- ===== PUBLIC POSTS ===== --}}
        <section>
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-2">Public Posts</p>
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <x-admin-stat
                    :href="route('admin.posts.index', ['status' => 'pending'])"
                    value="{{ $stats['pending_posts'] }}"
                    label="Pending Review"
                    color="teal"
                    icon="📝"
                    :badge="$stats['pending_posts'] > 0" />
                <x-admin-stat
                    :href="route('admin.posts.index', ['status' => 'published'])"
                    value="{{ $stats['published_posts'] }}"
                    label="Published"
                    color="teal"
                    icon="🌐" />
            </div>
        </section>

        </div>
        </details>
        @endrole
    </div>
</x-admin-layout>