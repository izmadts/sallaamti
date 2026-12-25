<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">New Course</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8 bg-white rounded-lg shadow-sm p-6">
            <form method="POST" action="{{ route('admin.courses.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <x-input-label value="Title" />
                    <x-text-input name="title" class="w-full mt-1" required />
                </div>
                <div>
                    <x-input-label value="Description" />
                    <!-- <textarea name="description" rows="3" class="border-gray-300 rounded-md w-full mt-1"></textarea> -->
                    <input id="trix-description" type="hidden" name="description" value="{{ old('description') }}">
                    <trix-editor input="trix-description"></trix-editor>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label value="Track" />
                        <select name="track" class="border-gray-300 rounded-md w-full mt-1" required>
                            <option value="quran">Quran & Islamic Learning</option>
                            <option value="skills">Digital Skills (IZMA)</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label value="Category" />
                        <x-text-input name="category" class="w-full mt-1" placeholder="Naazira / Tarjuma / Seerah — or Web Development / Digital Marketing for Skills" />
                    </div>
                </div>
                {{-- Owner, 25 Dec 2026: Digital Skills only. Paid before the final test. --}}
                <div>
                    <x-input-label value="Certificate fee (Rs) · Digital Skills only" />
                    <x-text-input type="number" name="certificate_fee" min="0" max="50000" step="500" class="w-full mt-1" placeholder="Empty = default Rs {{ number_format((int) setting('certificate_fee_default', \App\Models\Course::DEFAULT_CERTIFICATE_FEE)) }} · 0 = free" value="{{ old('certificate_fee') }}" />
                    <p class="text-xs text-gray-500 mt-1">Members pay this once before the final test opens (about Rs 3,000-5,000). Quran courses never ask for it.</p>
                    <x-input-error :messages="$errors->get('certificate_fee')" class="mt-1" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label value="Level" />
                        <x-text-input name="level" class="w-full mt-1" placeholder="Beginner" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label value="Recommended min age (optional)" />
                        <x-text-input type="number" name="min_age" min="1" max="120" class="w-full mt-1" />
                    </div>
                    <div>
                        <x-input-label value="Recommended max age (optional)" />
                        <x-text-input type="number" name="max_age" min="1" max="120" class="w-full mt-1" />
                    </div>
                </div>
                <div>
                    <x-input-label value="Thumbnail" />
                    <input type="file" name="thumbnail" accept="image/*" class="w-full mt-1">
                </div>
                <div class="flex items-center gap-2">
                    <input type="checkbox" name="is_published" value="1" id="is_published">
                    <label for="is_published" class="text-sm">Publish immediately</label>
                </div>
                <x-primary-button>Create Course</x-primary-button>
            </form>
        </div>
    </div>
</x-admin-layout>