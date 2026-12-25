<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Manage Courses</h2>
    </x-slot>

    {{-- Audit C1/C2/C4 (25 Dec 2026): cover, category, numbers and one "Go live" button per course. --}}
    <div class="py-6 sm:py-10">
        <div class="max-w-5xl mx-auto px-3 sm:px-6 lg:px-8 space-y-4">

            @if (session('status'))
                <p class="bg-green-50 text-green-800 rounded-lg p-3 text-sm">✅ {{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <p class="bg-red-50 text-red-700 rounded-lg p-3 text-sm">{{ $errors->first() }}</p>
            @endif

            <div class="flex justify-between items-center flex-wrap gap-3">
                <a href="{{ route('admin.courses.create') }}" class="inline-block bg-teal-700 hover:bg-teal-800 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm hover:-translate-y-0.5 transition">+ New Course</a>
                <div class="flex gap-2 text-sm overflow-x-auto">
                    @foreach (['' => 'All', 'quran' => '📖 Quran', 'skills' => '💻 Skills'] as $key => $label)
                        <a href="{{ route('admin.courses.index', array_filter(['track' => $key, 'state' => request('state'), 'q' => request('q')])) }}"
                            class="whitespace-nowrap px-3 py-1.5 rounded-full border-2 {{ (string) request('track') === $key ? 'border-teal-600 bg-teal-50 text-teal-700 font-semibold' : 'border-gray-200 text-gray-500' }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>

            <form method="GET" class="flex flex-wrap gap-2 items-center">
                <input type="hidden" name="track" value="{{ request('track') }}">
                <input name="q" value="{{ request('q') }}" placeholder="Search title or category" class="flex-1 min-w-[180px] border-gray-300 rounded-lg text-sm">
                <select name="state" class="border-gray-300 rounded-lg text-sm" onchange="this.form.submit()">
                    <option value="">Live + Draft</option>
                    <option value="live" @selected(request('state') === 'live')>🟢 Live only</option>
                    <option value="draft" @selected(request('state') === 'draft')>🟡 Draft only</option>
                </select>
                <button class="bg-gray-800 text-white text-sm px-4 py-2 rounded-lg">Search</button>
            </form>

            <div class="space-y-3">
                @forelse ($courses as $course)
                @php
                    $live = $course->is_published && $course->completion_approved_at;
                    $half = $course->is_published && ! $course->completion_approved_at;
                    $parts = preg_split('/\s+·\s+/u', $course->title, 2);
                    $passRate = $course->enrollments_count ? round($course->completed_count * 100 / $course->enrollments_count) : null;
                @endphp
                <div class="bg-white rounded-xl shadow-sm p-3 sm:p-4 flex gap-3 sm:gap-4 items-start border-l-4 {{ $live ? 'border-green-500' : ($half ? 'border-orange-400' : 'border-yellow-300') }}">
                    @if ($course->thumbnail)
                        <img src="{{ Storage::url($course->thumbnail) }}" alt="" class="w-20 h-12 sm:w-32 sm:h-[72px] object-cover rounded-lg flex-shrink-0 bg-gray-100">
                    @else
                        <div class="w-20 h-12 sm:w-32 sm:h-[72px] rounded-lg flex-shrink-0 bg-gray-100 flex items-center justify-center text-2xl">{{ $course->track === 'skills' ? '💻' : '📖' }}</div>
                    @endif

                    <div class="min-w-0 flex-1">
                        {{-- Urdu and English on separate lines so the line does not flip (C4) --}}
                        @if (count($parts) === 2)
                            <p class="font-semibold text-gray-800 leading-snug" dir="auto">{{ $parts[0] }}</p>
                            <p class="text-sm text-gray-600 leading-snug" dir="auto">{{ $parts[1] }}</p>
                        @else
                            <p class="font-semibold text-gray-800 leading-snug" dir="auto">{{ $course->title }}</p>
                        @endif

                        <div class="flex flex-wrap gap-1.5 mt-2 text-xs">
                            <span class="px-2 py-0.5 rounded-full font-semibold {{ $live ? 'bg-green-100 text-green-800' : ($half ? 'bg-orange-100 text-orange-800' : 'bg-yellow-100 text-yellow-800') }}">
                                {{ $live ? '🟢 Live' : ($half ? '🟠 Published, certificate closed' : '🟡 Draft') }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full {{ $course->track === 'skills' ? 'bg-teal-100 text-teal-700' : 'bg-purple-100 text-purple-700' }}">{{ $course->track === 'skills' ? 'Skills' : 'Quran' }}{{ $course->category ? ' · ' . $course->category : '' }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">{{ $course->lessons_count }} lessons</span>
                            <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">{{ $course->enrollments_count }} enrolled</span>
                            <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">{{ $course->completed_count }} finished{{ $passRate !== null ? ' (' . $passRate . '%)' : '' }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700">🏅 {{ $course->certificates_count }}</span>
                            @if ($course->track === 'skills')
                                <span class="px-2 py-0.5 rounded-full bg-pink-50 text-pink-700">Certificate fee Rs {{ number_format($course->certificateFee()) }}</span>
                            @endif
                        </div>

                        <div class="flex flex-wrap gap-2 mt-3">
                            @if (! $live)
                                <form method="POST" action="{{ route('admin.courses.go-live', $course) }}" onsubmit="return confirm('Go live? Students will see this course and can finish it and get the certificate.')">
                                    @csrf
                                    <button class="text-xs font-semibold text-white bg-green-600 hover:bg-green-700 px-3 py-1.5 rounded-lg shadow-sm">✅ Go live</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.courses.take-offline', $course) }}" onsubmit="return confirm('Hide this course from students?')">
                                    @csrf
                                    <button class="text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 px-3 py-1.5 rounded-lg">Hide</button>
                                </form>
                            @endif
                            <a href="{{ route('admin.courses.show', $course) }}" class="text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 px-3 py-1.5 rounded-lg">📚 Lessons</a>
                            <a href="{{ route('admin.courses.quiz.edit', $course) }}" class="text-xs font-semibold text-white bg-purple-600 hover:bg-purple-700 px-3 py-1.5 rounded-lg">📝 Final quiz</a>
                            <a href="{{ route('admin.courses.edit', $course) }}" class="text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 px-3 py-1.5 rounded-lg">✏️ Edit</a>
                            @if ($course->is_published)
                                <a href="{{ route('courses.show', $course->slug) }}" target="_blank" class="text-xs font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 px-3 py-1.5 rounded-lg">👁 View</a>
                            @endif
                        </div>
                    </div>
                </div>
                @empty
                <p class="p-6 text-center text-sm text-gray-400 bg-white rounded-xl">No courses found.</p>
                @endforelse
            </div>
            {{ $courses->links() }}
        </div>
    </div>
</x-admin-layout>
