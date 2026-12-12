{{-- Height as "5 ft 9 in" / "5 فٹ 9 انچ" (owner, 12 Dec 2026); the stored
     value stays 5'9". A value not on the list (typed in before) opens the
     "Other" box with it. Shared by the member and admin wizards. --}}
@php
    $heightChoices = \App\Support\NikahOptions::heightChoices();
    $heightValue = (string) ($heightValue ?? '');
    $heightIsOther = $heightValue !== '' && $heightValue !== 'Other' && !array_key_exists($heightValue, $heightChoices);
    $heightSelected = $heightIsOther ? 'Other' : $heightValue;
    $heightOtherValue = ($heightOther ?? '') !== '' ? $heightOther : ($heightIsOther ? $heightValue : '');
@endphp
<div x-data="{ height: @js($heightSelected) }">
    <x-input-label for="height" :value="__('db.Height')" />
    <select id="height" name="height" x-model="height" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
        <option value="">{{ __('db.Select') }}</option>
        @foreach ($heightChoices as $val => $label)
        <option value="{{ $val }}" {{ $heightSelected === $val ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
        <option value="Other" {{ $heightSelected === 'Other' ? 'selected' : '' }}>{{ __('db.Other') }}</option>
    </select>
    <div x-show="height === 'Other'" x-cloak class="mt-2">
        <x-text-input name="height_other" type="text" class="w-full" :value="$heightOtherValue"
            placeholder="{{ __('db.e.g. 6 ft 2 in') }}" x-bind:required="height === 'Other'" />
    </div>
</div>
