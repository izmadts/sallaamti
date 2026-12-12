{{-- Education from a fixed list with N/A and Other (owner, 12 Dec 2026).
     A value typed in before that isn't on the list opens "Other" with it. --}}
@php
    $educationLevels = \App\Support\NikahOptions::EDUCATION_LEVELS;
    $educationValue = (string) ($educationValue ?? '');
    $educationIsOther = $educationValue !== '' && !in_array($educationValue, $educationLevels, true);
    $educationSelected = $educationIsOther ? 'Other' : $educationValue;
    $educationOtherValue = ($educationOther ?? '') !== '' ? $educationOther : ($educationIsOther ? $educationValue : '');
@endphp
<div x-data="{ education: @js($educationSelected) }">
    <x-input-label for="education" :value="__('db.Education')" />
    <select id="education" name="education" x-model="education" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
        <option value="">{{ __('db.Select') }}</option>
        @foreach ($educationLevels as $level)
        <option value="{{ $level }}" {{ $educationSelected === $level ? 'selected' : '' }}>{{ __('db.' . $level) }}</option>
        @endforeach
    </select>
    <div x-show="education === 'Other'" x-cloak class="mt-2">
        <x-text-input name="education_other" type="text" class="w-full" :value="$educationOtherValue"
            placeholder="{{ __('db.Please write your education') }}" x-bind:required="education === 'Other'" />
    </div>
</div>
