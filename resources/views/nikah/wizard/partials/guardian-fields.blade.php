{{-- Guardian name, phone and "Guardian's relation to you" (owner, 12 Dec
     2026: the old "Relation" label wasn't clear). All three are required.
     The relation is a dropdown; "Other" opens a box and that text is what
     gets saved. Shared by the member and admin wizards; the admin walk-in
     passes guardianContactRequired false (number can be added later). --}}
@php
    $relations = \App\Support\NikahOptions::GUARDIAN_RELATIONS;
    $relValue = (string) ($guardianRelation ?? '');
    $relIsOther = $relValue !== '' && !in_array($relValue, $relations, true);
    $relLabels = [
        'Self' => 'Self (I am my own guardian)',
    ];
@endphp
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4"
    x-data="{ rel: @js($relIsOther ? 'Other' : $relValue), relOther: @js($relIsOther ? $relValue : '') }">
    <div>
        <x-input-label for="guardian_name" :value="__('db.Guardian Name (Sarparast Family)') . ' *'" />
        <x-text-input id="guardian_name" name="guardian_name" type="text" class="w-full mt-1" :value="$guardianName ?? ''" required
            placeholder="{{ __('db.e.g. Muhammad Ahmed') }}" title="{{ __('db.Your Wali/guardian\'s full name. So we can involve your family in the process.') }}" />
    </div>
    <div>
        @php $contactRequired = $guardianContactRequired ?? true; @endphp
        <x-input-label for="guardian_contact" :value="__('db.Guardian Contact Number (Sarparast Family)') . ($contactRequired ? ' *' : '')" />
        <x-text-input id="guardian_contact" name="guardian_contact" type="tel" class="w-full mt-1" :value="$guardianContact ?? ''" :required="$contactRequired"
            placeholder="{{ __('db.e.g. 03001234567') }}" title="{{ __('db.A number where we or an interested family can reach your guardian.') }}" />
    </div>
    <div>
        <x-input-label for="guardian_relation_choice" :value="__('db.Guardian\'s relation to you') . ' *'" />
        <select id="guardian_relation_choice" x-model="rel" required class="border-gray-300 rounded-md shadow-sm w-full mt-1"
            title="{{ __('db.Who is your guardian to you? Pick Self if you are your own guardian.') }}">
            <option value="">{{ __('db.Select') }}</option>
            @foreach ($relations as $r)
            <option value="{{ $r }}">{{ __('db.' . ($relLabels[$r] ?? $r)) }}</option>
            @endforeach
        </select>
        <div x-show="rel === 'Other'" x-cloak class="mt-2">
            <input type="text" x-model="relOther" x-bind:required="rel === 'Other'" maxlength="100"
                class="border-gray-300 rounded-md shadow-sm w-full" placeholder="{{ __('db.e.g. Cousin') }}">
        </div>
        <input type="hidden" name="guardian_relation" :value="rel === 'Other' ? relOther : rel">
    </div>
</div>
