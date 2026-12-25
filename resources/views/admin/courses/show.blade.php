<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm min-w-0">
            <a href="{{ route('admin.courses.index') }}" class="text-teal-700 hover:underline whitespace-nowrap">← Courses</a>
            <span class="text-gray-300">/</span>
            <span class="font-semibold text-gray-800 truncate" dir="auto">{{ $course->title }}</span>
        </div>
    </x-slot>

    <div class="py-4 sm:py-8">
        <div class="max-w-3xl mx-auto px-1 sm:px-6 lg:px-8 space-y-4">

            {{-- Course at a glance (audit C3, 25 Dec 2026) --}}
            @php
                $enrolled = $course->enrollments()->count();
                $finished = $course->enrollments()->whereNotNull('completed_at')->count();
                $certs = $course->certificates()->count();
                $live = $course->is_published && $course->completion_approved_at;
            @endphp
            <div class="bg-white rounded-xl shadow-sm p-4 border-l-4 {{ $live ? 'border-green-500' : 'border-yellow-400' }}">
                <div class="flex flex-wrap gap-2 text-xs font-semibold">
                    <span class="px-2 py-1 rounded-full {{ $live ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">{{ $live ? '🟢 Live' : ($course->is_published ? '🟠 Published, certificate closed' : '🟡 Draft') }}</span>
                    <span class="px-2 py-1 rounded-full bg-gray-100 text-gray-700">{{ $course->lessons->count() }} lessons</span>
                    <span class="px-2 py-1 rounded-full bg-blue-50 text-blue-700">{{ $enrolled }} enrolled</span>
                    <span class="px-2 py-1 rounded-full bg-blue-50 text-blue-700">{{ $finished }} finished{{ $enrolled ? ' (' . round($finished * 100 / $enrolled) . '%)' : '' }}</span>
                    <span class="px-2 py-1 rounded-full bg-amber-50 text-amber-700">🏅 {{ $certs }} certificates</span>
                </div>
                <div class="flex flex-wrap gap-2 mt-3">
                    @unless ($live)
                        <form method="POST" action="{{ route('admin.courses.go-live', $course) }}" onsubmit="return confirm('Go live? Students will see this course and can finish it and get the certificate.')">
                            @csrf
                            <button class="text-sm font-semibold text-white bg-green-600 hover:bg-green-700 px-4 py-2 rounded-lg">✅ Go live</button>
                        </form>
                    @endunless
                    <a href="{{ route('admin.courses.lessons.create', $course) }}" class="text-sm font-semibold text-white bg-gray-800 hover:bg-gray-700 px-4 py-2 rounded-lg">+ Add Lesson</a>
                    <a href="{{ route('admin.courses.quiz.edit', $course) }}" class="text-sm font-semibold text-white bg-purple-600 hover:bg-purple-700 px-4 py-2 rounded-lg">📝 Final quiz</a>
                    <a href="{{ route('admin.courses.edit', $course) }}" class="text-sm font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 px-4 py-2 rounded-lg">✏️ Edit course</a>
                    @if ($course->is_published)<a href="{{ route('courses.show', $course->slug) }}" target="_blank" class="text-sm font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 px-4 py-2 rounded-lg">👁 View</a>@endif
                </div>
            </div>
            <div class="bg-white rounded-lg shadow-sm divide-y">
                @foreach ($course->lessons as $lesson)
                <div class="p-4 flex justify-between items-center">
                    <span>{{ $lesson->order }}. {{ $lesson->title }}</span>
                    <div class="flex gap-3">
                        <a href="{{ route('admin.lessons.edit', $lesson) }}" class="text-sm text-blue-600">Edit</a>
                        <a href="{{ route('admin.lessons.quiz.edit', $lesson) }}" class="text-sm text-purple-600">Lesson Quiz</a>
                        <form method="POST" action="{{ route('admin.lessons.destroy', $lesson) }}" onsubmit="return confirm('Delete this lesson?')">
                            @csrf @method('DELETE')
                            <button class="text-sm text-red-600">Delete</button>
                        </form>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</x-admin-layout>