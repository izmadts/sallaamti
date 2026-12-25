<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm min-w-0">
            <a href="{{ route('admin.courses.show', $course) }}" class="text-teal-700 hover:underline whitespace-nowrap">← {{ \Illuminate\Support\Str::limit($course->title, 30) }}</a>
            <span class="text-gray-300">/</span>
            <span class="font-semibold text-gray-800 truncate" dir="auto">Edit</span>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8 bg-white rounded-lg shadow-sm p-6">
            <form method="POST" action="{{ route('admin.courses.update', $course) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <x-input-label value="Title" />
                    <x-text-input name="title" class="w-full mt-1" value="{{ $course->title }}" required />
                </div>
                <div>
                    <x-input-label value="Description" />
                    <!-- <textarea name="description" rows="3" class="border-gray-300 rounded-md w-full mt-1">{{ $course->description }}</textarea> -->
                    <input id="trix-description" type="hidden" name="description" value="{{ $course->description }}">
                    <trix-editor input="trix-description"></trix-editor>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label value="Track" />
                        <select name="track" class="border-gray-300 rounded-md w-full mt-1" required>
                            <option value="quran" {{ $course->track === 'quran' ? 'selected' : '' }}>Quran & Islamic Learning</option>
                            <option value="skills" {{ $course->track === 'skills' ? 'selected' : '' }}>Digital Skills (IZMA)</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label value="Category" />
                        <x-text-input name="category" class="w-full mt-1" placeholder="Naazira / Tarjuma / Seerah — or Web Development / Digital Marketing for Skills" value="{{ $course->category }}" />
                    </div>
                </div>
                {{-- Owner, 25 Dec 2026: Digital Skills only. Paid before the final test. --}}
                <div>
                    <x-input-label value="Certificate fee (Rs) · Digital Skills only" />
                    <x-text-input type="number" name="certificate_fee" min="0" max="50000" step="500" class="w-full mt-1" placeholder="Empty = default Rs {{ number_format((int) setting('certificate_fee_default', \App\Models\Course::DEFAULT_CERTIFICATE_FEE)) }} · 0 = free" value="{{ $course->certificate_fee }}" />
                    <p class="text-xs text-gray-500 mt-1">Members pay this once before the final test opens (about Rs 3,000-5,000). Quran courses never ask for it.</p>
                    <x-input-error :messages="$errors->get('certificate_fee')" class="mt-1" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label value="Level" />
                        <x-text-input name="level" class="w-full mt-1" placeholder="Beginner" value="{{ $course->level }}" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label value="Recommended min age (optional)" />
                        <x-text-input type="number" name="min_age" min="1" max="120" class="w-full mt-1" value="{{ $course->min_age }}" />
                    </div>
                    <div>
                        <x-input-label value="Recommended max age (optional)" />
                        <x-text-input type="number" name="max_age" min="1" max="120" class="w-full mt-1" value="{{ $course->max_age }}" />
                    </div>
                </div>
                <div>
                    <x-input-label value="Thumbnail" />
                    <input type="file" name="thumbnail" accept="image/*" class="w-full mt-1">
                </div>
                <div class="flex items-center gap-2">
                    {{-- Keeps the saved state (it used to start unticked, so saving an edit unpublished the course). --}}
                    <input type="checkbox" name="is_published" value="1" id="is_published" {{ old('is_published', $course->is_published) ? 'checked' : '' }}>
                    <label for="is_published" class="text-sm">Published</label>
                </div>
                {{-- Owner (2 Dec 2026): short admin approval before anyone can complete the course or request its certificate. --}}
                <div class="rounded-md p-3" style="background:#f0fdf4;border:1px solid #bbf7d0">
                    <div class="flex items-center gap-2">
                        <input type="checkbox" name="completion_approved" value="1" id="completion_approved" {{ $course->completion_approved_at ? 'checked' : '' }} {{ $course->lessons()->exists() ? '' : 'disabled' }}>
                        <label for="completion_approved" class="text-sm font-semibold">Approved: content is complete, members can finish this course and request a certificate</label>
                    </div>
                    @if (!$course->lessons()->exists())
                    <p class="text-xs text-red-600 mt-1">This course has no lessons yet, so it cannot be approved.</p>
                    @elseif ($course->completion_approved_at)
                    <p class="text-xs text-gray-500 mt-1">Approved {{ $course->completion_approved_at->format('d M Y') }}{{ $course->completionApprover ? ' by ' . $course->completionApprover->name : '' }}.</p>
                    @else
                    <p class="text-xs text-amber-700 mt-1">Not approved: members can watch lessons, but the final quiz and certificate stay closed.</p>
                    @endif
                </div>
                <x-primary-button>Update Course</x-primary-button>
            </form>
        </div>
    </div>
</x-admin-layout>