<x-admin-layout>
    @php
        $editing = $challenge->exists;
        $val = fn (string $field) => old($field, $challenge->{$field});
        $date = fn (string $field) => old($field, $challenge->{$field}?->format('Y-m-d'));
        $time = fn (string $field) => old($field, $challenge->{$field} ? substr((string) $challenge->{$field}, 0, 5) : null);
        $input = 'w-full mt-1 border-gray-300 rounded-lg shadow-sm focus:border-teal-500 focus:ring-teal-500';
    @endphp

    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.challenges.index') }}" class="text-gray-400 hover:text-gray-600">Trends &amp; Challenges</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">{{ $editing ? 'Edit challenge' : 'New challenge' }}</span>
        </div>
    </x-slot>

    <form method="POST" enctype="multipart/form-data"
        action="{{ $editing ? route('admin.challenges.update', $challenge) : route('admin.challenges.store') }}"
        x-data="{ windowType: @js($val('window_type') ?? 'any') }"
        class="max-w-4xl space-y-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        {{-- Title and link --}}
        <div class="bg-white rounded-xl shadow-sm p-5 space-y-4">
            <h2 class="font-bold text-gray-800">📝 Title</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="text-sm font-medium text-gray-700">Title (Urdu) <span class="text-red-500">*</span></label>
                    <input name="title" dir="rtl" value="{{ $val('title') }}" required class="{{ $input }}">
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Title (English)</label>
                    <input name="title_en" value="{{ $val('title_en') }}" class="{{ $input }}">
                </div>
            </div>
            <div>
                <label class="text-sm font-medium text-gray-700">Link name</label>
                <div class="flex items-center mt-1">
                    <span class="text-sm text-gray-400 px-2">{{ url('/c') }}/</span>
                    <input name="slug" value="{{ $val('slug') }}" placeholder="made from the English title if empty" class="flex-1 border-gray-300 rounded-lg shadow-sm focus:border-teal-500 focus:ring-teal-500">
                </div>
                @if ($editing)<p class="text-xs text-amber-700 mt-1">Changing it breaks links already shared on WhatsApp.</p>@endif
            </div>
        </div>

        {{-- Text --}}
        <div class="bg-white rounded-xl shadow-sm p-5 space-y-4">
            <h2 class="font-bold text-gray-800">📖 Text shown to members</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="text-sm font-medium text-gray-700">Description (Urdu)</label>
                    <textarea name="description" dir="rtl" rows="4" class="{{ $input }}">{{ $val('description') }}</textarea>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Description (English)</label>
                    <textarea name="description_en" rows="4" class="{{ $input }}">{{ $val('description_en') }}</textarea>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Why (ayah / hadith text, Urdu)</label>
                    <textarea name="why_text" dir="rtl" rows="3" class="{{ $input }}">{{ $val('why_text') }}</textarea>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Why (English)</label>
                    <textarea name="why_text_en" rows="3" class="{{ $input }}">{{ $val('why_text_en') }}</textarea>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Reference (Urdu)</label>
                    <input name="why_ref" dir="rtl" value="{{ $val('why_ref') }}" placeholder="سورۃ ...، آیت ..." class="{{ $input }}">
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Reference (English)</label>
                    <input name="why_ref_en" value="{{ $val('why_ref_en') }}" placeholder="Surah ..., verse ..." class="{{ $input }}">
                </div>
            </div>
            <p class="text-xs text-gray-500">Copy Quran and hadith text from quran.com or a hadith collection, never type it from memory.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="text-sm font-medium text-gray-700">Rules (Urdu), one per line</label>
                    <textarea name="rules" dir="rtl" rows="6" class="{{ $input }}">{{ $val('rules') }}</textarea>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Rules (English), one per line</label>
                    <textarea name="rules_en" rows="6" class="{{ $input }}">{{ $val('rules_en') }}</textarea>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Tick button text (Urdu)</label>
                    <input name="checkin_label" dir="rtl" value="{{ $val('checkin_label') }}" placeholder="الحمدللہ، آج ادا کیا" class="{{ $input }}">
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Tick button text (English)</label>
                    <input name="checkin_label_en" value="{{ $val('checkin_label_en') }}" placeholder="Alhamdulillah, done today" class="{{ $input }}">
                </div>
            </div>
        </div>

        {{-- Schedule --}}
        <div class="bg-white rounded-xl shadow-sm p-5 space-y-4">
            <h2 class="font-bold text-gray-800">🗓️ Dates and daily tick</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="text-sm font-medium text-gray-700">Starts on <span class="text-red-500">*</span></label>
                    <input type="date" name="starts_on" value="{{ $date('starts_on') }}" required class="{{ $input }}">
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Ends on</label>
                    <input type="date" name="ends_on" value="{{ $date('ends_on') }}" class="{{ $input }}">
                    <p class="text-xs text-gray-400 mt-1">Empty = never ends.</p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Target days <span class="text-red-500">*</span></label>
                    <input type="number" name="target_days" min="1" max="1000" value="{{ $val('target_days') }}" required class="{{ $input }}">
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">When can members tick? <span class="text-red-500">*</span></label>
                    <select name="window_type" x-model="windowType" class="{{ $input }}">
                        @foreach ($windowTypes as $key => $label)
                        <option value="{{ $key }}" @selected($val('window_type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="windowType === 'custom'" x-cloak>
                    <label class="text-sm font-medium text-gray-700">From (Pakistan time)</label>
                    <input type="time" name="window_start" value="{{ $time('window_start') }}" class="{{ $input }}">
                </div>
                <div x-show="windowType === 'custom'" x-cloak>
                    <label class="text-sm font-medium text-gray-700">To</label>
                    <input type="time" name="window_end" value="{{ $time('window_end') }}" class="{{ $input }}">
                </div>
            </div>
        </div>

        {{-- Look and placement --}}
        <div class="bg-white rounded-xl shadow-sm p-5 space-y-4">
            <h2 class="font-bold text-gray-800">🎨 Cover, category and links</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="text-sm font-medium text-gray-700">Category <span class="text-red-500">*</span></label>
                    <select name="category" class="{{ $input }}">
                        @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected($val('category') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Order in the list</label>
                    <input type="number" name="sort_order" min="0" value="{{ $val('sort_order') }}" class="{{ $input }}">
                    <p class="text-xs text-gray-400 mt-1">Smaller numbers show first.</p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">WhatsApp group link</label>
                    <input type="url" name="whatsapp_group_url" value="{{ $val('whatsapp_group_url') }}" placeholder="https://chat.whatsapp.com/..." class="{{ $input }}">
                    <p class="text-xs text-gray-400 mt-1">Empty = the official Sallaamti group.</p>
                </div>
            </div>
            <div class="flex flex-wrap items-start gap-4">
                @if ($challenge->coverUrl())
                <div>
                    <img src="{{ $challenge->coverUrl() }}" alt="" class="w-40 h-24 object-cover rounded-lg">
                    <label class="flex items-center gap-1 text-xs text-red-600 mt-1"><input type="checkbox" name="remove_cover" value="1" class="rounded"> Remove cover</label>
                </div>
                @endif
                <div class="flex-1 min-w-[200px]">
                    <label class="text-sm font-medium text-gray-700">{{ $challenge->coverUrl() ? 'Replace cover image' : 'Cover image' }}</label>
                    <input type="file" name="cover" accept="image/*" class="block w-full mt-1 text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-50 file:px-3 file:py-2 file:text-teal-800 file:font-semibold">
                    <p class="text-xs text-gray-400 mt-1">Wide picture, up to 4 MB.</p>
                </div>
            </div>
            <div class="space-y-2">
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_worship" value="1" class="rounded mt-0.5" @checked(old('is_worship', $challenge->is_worship))>
                    <span><strong>Worship challenge</strong> (namaz, Quran, fasting…): the tick button says "Alhamdulillah" and members are told their own count stays private.</span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_published" value="1" class="rounded mt-0.5" @checked(old('is_published', $challenge->is_published))>
                    <span><strong>Published</strong>: members can see and join it on the website and in the app.</span>
                </label>
            </div>
        </div>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="text-white font-semibold px-6 py-2.5 rounded-lg shadow-sm hover:-translate-y-0.5 hover:shadow transition" style="background:#0d6b6b">
                {{ $editing ? 'Save changes' : 'Create challenge' }}
            </button>
            <a href="{{ $editing ? route('admin.challenges.show', $challenge) : route('admin.challenges.index') }}" class="px-5 py-2.5 rounded-lg text-gray-600 bg-gray-100 hover:bg-gray-200">Cancel</a>
        </div>
    </form>

    @if ($editing)
    @can('challenges.delete')
    <form method="POST" action="{{ route('admin.challenges.destroy', $challenge) }}" class="max-w-4xl mt-6"
        onsubmit="return confirm('Delete this challenge? This cannot be undone.')">
        @csrf @method('DELETE')
        <button class="text-sm font-semibold text-red-600 hover:underline">🗑 Delete challenge</button>
        <span class="text-xs text-gray-400">Only possible while nobody has joined.</span>
    </form>
    @endcan
    @endif
</x-admin-layout>
