{{-- A required partner preference: tick one or more options, or "Any"
     (owner, 12 Dec 2026). Ticking Any clears the others and the other way
     round. Stored as a comma list or "Any" — see NikahOptions::prefStore().
     $name, $label, $choices (value => label), $stored (current stored value). --}}
@php
    $storedRaw = $stored ?? '';
    $isAny = $storedRaw === \App\Support\NikahOptions::ANY;
    $picked = is_array($storedRaw) ? $storedRaw : \App\Support\NikahOptions::prefList($storedRaw);
    if (is_array($storedRaw) && in_array(\App\Support\NikahOptions::ANY, $storedRaw, true)) {
        $isAny = true;
        $picked = [];
    }
@endphp
<div x-data="{ any: @js($isAny), picked: @js(array_values($picked)) }" class="sm:col-span-2">
    <x-input-label :value="$label . ' *'" />
    <p class="text-xs text-gray-500 mt-0.5">{{ __('db.Pick one or more, or Any.') }}</p>
    <div class="flex flex-wrap gap-2 mt-2">
        <label class="inline-flex items-center gap-1.5 text-sm font-medium px-3 py-1.5 rounded-full border cursor-pointer transition hover:-translate-y-0.5"
            :class="any ? 'bg-teal-600 text-white border-teal-600' : 'bg-white text-gray-700 border-gray-300'">
            <input type="checkbox" name="{{ $name }}[]" value="{{ \App\Support\NikahOptions::ANY }}" x-model="any"
                @change="if (any) picked = []" class="rounded text-teal-600" :checked="any">
            {{ __('db.Any') }}
        </label>
        @foreach ($choices as $val => $text)
        <label class="inline-flex items-center gap-1.5 text-sm font-medium px-3 py-1.5 rounded-full border cursor-pointer transition hover:-translate-y-0.5"
            :class="picked.includes(@js($val)) ? 'bg-teal-600 text-white border-teal-600' : 'bg-white text-gray-700 border-gray-300'">
            <input type="checkbox" name="{{ $name }}[]" value="{{ $val }}" x-model="picked" @change="if (picked.length) any = false" class="rounded text-teal-600">
            {{ $text }}
        </label>
        @endforeach
    </div>
    @error($name)
    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
    @enderror
</div>
