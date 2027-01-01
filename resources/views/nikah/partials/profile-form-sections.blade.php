{{-- The nikah profile edit form, in the shared wizard order (owner, 12 Dec
     2026). Used by the member's own edit page and the staff edit page
     ($staffMode true: gender stays editable, super admins also get email). --}}
@php $staffMode = $staffMode ?? false; @endphp
{{-- Sections in the shared wizard order (owner, 12 Dec 2026):
     Basic → Deen & Education → Family & Guardian →
     About & Partner Preferences → Photo & Visibility. --}}
@php
    $ms = old('marital_status', $profile->marital_status);
    $hasKidsRaw = old('has_children', $profile->has_children);
    $hasKids = $hasKidsRaw === null || $hasKidsRaw === '' ? '' : ($hasKidsRaw ? '1' : '0');
    $livingVal = old('living_situation', $profile->living_situation);
    $familyStatuses = \App\Support\NikahOptions::FAMILY_DETAIL_STATUSES;
    $accountGender = $profile->user?->gender;
@endphp
<x-nikah-section :title="'1. ' . __('db.Basic Info')" icon="🧍" color="blue">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-data="{ maritalStatus: @js($ms), hasChildren: @js($hasKids), family: @js($familyStatuses) }">
        <div>
            <x-input-label for="date_of_birth" :value="__('db.Date of Birth')" />
            <x-text-input id="date_of_birth" name="date_of_birth" type="date" class="w-full mt-1"
                :value="old('date_of_birth', $profile->date_of_birth?->toDateString())" required
                max="{{ now()->subYears(18)->toDateString() }}" min="{{ now()->subYears(100)->toDateString() }}"
                title="{{ __('db.You must be at least 18 years old to create a Nikah profile.') }}" />
        </div>
        <div>
            <x-input-label for="gender" :value="__('db.Gender')" />
            @if ($accountGender && !$staffMode)
                <div id="gender" class="mt-1 px-3 py-2 rounded-md bg-gray-50 border border-gray-200 text-gray-800">
                    {{ $accountGender === 'female' ? __('db.Female') : __('db.Male') }}
                </div>
                <p class="text-xs text-gray-400 mt-1">{{ __('db.Taken from your account. You can change it in your account profile.') }}</p>
            @else
                @php $genderVal = old('gender', $accountGender ?? ''); @endphp
                <select id="gender" name="gender" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                    <option value="">{{ __('db.Select') }}</option>
                    <option value="male" {{ $genderVal === 'male' ? 'selected' : '' }}>{{ __('db.Male') }}</option>
                    <option value="female" {{ $genderVal === 'female' ? 'selected' : '' }}>{{ __('db.Female') }}</option>
                </select>
                @if ($staffMode)
                <p class="text-xs text-gray-400 mt-1">{{ __('db.This also updates their account — used for opposite-gender matching.') }}</p>
                @endif
            @endif
        </div>
        @if ($staffMode && auth()->user()->hasRole('super_admin'))
        <div>
            <x-input-label for="email" :value="__('db.Email')" />
            <x-text-input id="email" name="email" type="email" class="w-full mt-1"
                :value="old('email', $profile->user?->email)" placeholder="{{ __('db.e.g. name@example.com') }}" />
            <p class="text-xs text-gray-400 mt-1">{{ __('db.Links/corrects the email on their account — super admin only.') }}</p>
        </div>
        @endif
        @include('nikah.wizard.partials.height-field', ['heightValue' => old('height', $profile->height), 'heightOther' => old('height_other', '')])
        <div>
            <x-input-label for="marital_status" :value="__('db.Marital Status')" />
            <select id="marital_status" name="marital_status" required x-model="maritalStatus" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                title="{{ __('db.Please be honest. This matters for compatibility and is checked against your CNIC where relevant.') }}">
                @foreach (\App\Support\NikahOptions::MARITAL_STATUSES as $val => $label)
                <option value="{{ $val }}" {{ $ms === $val ? 'selected' : '' }}>{{ __('db.' . $label) }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="family.includes(maritalStatus)" x-cloak>
            <x-input-label for="has_children" :value="__('db.Do You Have Children?')" />
            <select id="has_children" name="has_children" x-model="hasChildren" x-bind:required="family.includes(maritalStatus)" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                <option value="">{{ __('db.Select') }}</option>
                <option value="1" {{ $hasKids === '1' ? 'selected' : '' }}>{{ __('db.Yes') }}</option>
                <option value="0" {{ $hasKids === '0' ? 'selected' : '' }}>{{ __('db.No') }}</option>
            </select>
        </div>
        <div x-show="family.includes(maritalStatus) && hasChildren === '1'" x-cloak>
            <x-input-label for="children_count" :value="__('db.Number of Children')" />
            <x-text-input id="children_count" name="children_count" type="number" min="1" max="20" class="w-full mt-1"
                :value="old('children_count', $profile->children_count)" />
        </div>
        <div x-show="family.includes(maritalStatus)" x-cloak>
            <x-input-label for="living_situation" :value="__('db.Who Do You Currently Live With?')" />
            <select id="living_situation" name="living_situation" x-bind:required="family.includes(maritalStatus)" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                <option value="">{{ __('db.Select') }}</option>
                @foreach (['alone' => 'Alone', 'with_mother' => 'With Mother', 'with_father' => 'With Father', 'with_maternal_grandparents' => 'With Maternal Grandparents', 'with_paternal_grandparents' => 'With Paternal Grandparents', 'with_children' => 'With My Children', 'other' => 'Other'] as $val => $label)
                <option value="{{ $val }}" {{ $livingVal === $val ? 'selected' : '' }}>{{ __('db.' . $label) }}</option>
                @endforeach
            </select>
        </div>
        <x-country-state-city-fields
            :country-value="old('country', $profile->country ?: 'Pakistan')"
            :state-value="old('state', $profile->state)"
            :city-value="old('city', $profile->city ?: $profile->user?->city)"
            :country-required="true"
            :state-required="true"
            :city-required="true"
            :all-states="$countryStates" />
        <div>
            <x-input-label for="address" :value="__('db.Address')" />
            <x-text-input id="address" name="address" type="text" class="w-full mt-1" :value="old('address', $profile->address)"
                placeholder="{{ __('db.Street / area (optional)') }}" title="{{ __('db.Your street address or area, optional, never shown to other members.') }}" />
        </div>
    </div>
</x-nikah-section>

<x-nikah-section :title="'2. ' . __('db.Deen & Education')" icon="🕌" color="emerald">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @php
            $knownSects = array_diff(\App\Support\NikahOptions::SECTS, ['Other']);
            $currentSect = old('sect', $profile->sect);
            $isOtherSect = $currentSect && !in_array($currentSect, $knownSects);
        @endphp
        <div x-data="{ sect: @js($isOtherSect ? 'Other' : $currentSect) }">
            <x-input-label for="sect" :value="__('db.Sect')" />
            <select id="sect" name="sect" x-model="sect" required class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                title="{{ __('db.Your school of thought, helps us match you with someone compatible.') }}">
                <option value="">{{ __('db.Select Sect') }}</option>
                @foreach (\App\Support\NikahOptions::SECTS as $sectOpt)
                <option value="{{ $sectOpt }}">{{ __('db.' . $sectOpt) }}</option>
                @endforeach
            </select>
            <div x-show="sect === 'Other'" x-cloak class="mt-2">
                <x-text-input name="sect_other" type="text" class="w-full" placeholder="{{ __('db.Please specify your sect') }}" :value="old('sect_other', $isOtherSect ? $currentSect : '')" />
            </div>
        </div>
        <div>
            <x-input-label for="prayer_frequency" :value="__('db.Prayer (Salah) Regularity')" />
            <select id="prayer_frequency" name="prayer_frequency" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                title="{{ __('db.How regularly you pray, helps match people at a similar stage of practice.') }}">
                <option value="">{{ __('db.Prefer not to say') }}</option>
                @foreach (['always' => __('db.Always, 5 times a day'), 'usually' => __('db.Usually'), 'sometimes' => __('db.Sometimes'), 'rarely' => __('db.Rarely')] as $val => $label)
                <option value="{{ $val }}" {{ old('prayer_frequency', $profile->prayer_frequency) === $val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="hijab_or_beard" :value="__('db.Hijab (for sisters) / Beard (for brothers)')" />
            <select id="hijab_or_beard" name="hijab_or_beard" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                title="{{ __('db.Sisters: do you wear hijab? Brothers: do you keep a beard?') }}">
                <option value="">{{ __('db.Prefer not to say') }}</option>
                @foreach (['yes' => __('db.Yes'), 'sometimes' => __('db.Sometimes'), 'no' => __('db.No')] as $val => $label)
                <option value="{{ $val }}" {{ old('hijab_or_beard', $profile->hijab_or_beard) === $val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="smokes" :value="__('db.Smoking')" />
            <select id="smokes" name="smokes" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                title="{{ __('db.Be honest, many members filter matches by this.') }}">
                <option value="">{{ __('db.Prefer not to say') }}</option>
                @foreach (['no' => __('db.No'), 'occasionally' => __('db.Occasionally'), 'yes' => __('db.Yes')] as $val => $label)
                <option value="{{ $val }}" {{ old('smokes', $profile->smokes) === $val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="diet" :value="__('db.Diet')" />
            <select id="diet" name="diet" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                title="{{ __('db.How strict you are about halal food.') }}">
                <option value="">{{ __('db.Prefer not to say') }}</option>
                @foreach (['halal_only' => __('db.Halal only'), 'halal_mostly' => __('db.Halal, mostly'), 'no_restriction' => __('db.No restriction')] as $val => $label)
                <option value="{{ $val }}" {{ old('diet', $profile->diet) === $val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        @include('nikah.wizard.partials.education-field', ['educationValue' => old('education', $profile->education), 'educationOther' => old('education_other', '')])
        <div>
            <x-input-label for="profession" :value="__('db.Profession')" />
            <x-text-input id="profession" name="profession" type="text" class="w-full mt-1" :value="old('profession', $profile->profession)" required
                placeholder="{{ __('db.e.g. Software Engineer, Teacher, Doctor') }}" title="{{ __('db.What you currently do for work.') }}" />
        </div>
    </div>
</x-nikah-section>

<x-nikah-section :title="'3. ' . __('db.Family & Guardian')" icon="👨‍👩‍👧" color="amber">
    @include('nikah.wizard.partials.guardian-fields', [
        'guardianName' => old('guardian_name', $profile->guardian_name),
        'guardianContact' => old('guardian_contact', $profile->guardian_contact),
        'guardianRelation' => old('guardian_relation', $profile->guardian_relation),
    ])
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
        <div>
            <x-input-label for="caste" :value="__('db.Caste (optional)')" />
            <x-text-input id="caste" name="caste" type="text" class="w-full mt-1" :value="old('caste', $profile->caste)"
                placeholder="{{ __('db.e.g. Rajput, Sheikh, Syed') }}" title="{{ __('db.Only if caste/biradari matters to your family, leave blank if not.') }}" />
        </div>
        {{-- Owner (21 Nov 2026): social-class terms — see the create wizard's matching comment. --}}
        <div>
            <x-input-label for="family_type" :value="__('db.Family Type')" />
            <x-searchable-select name="family_type" :options="\App\Support\NikahOptions::FAMILY_TYPES" :value="old('family_type', $profile->family_type)"
                placeholder="{{ __('db.Type to search, scroll, or pick from the list') }}" title="{{ __('db.Your family\'s social standing.') }}" />
        </div>
        @php
            $commonLanguages = \App\Support\NikahOptions::LANGUAGES;
            if (old('languages') !== null || old('language_other') !== null) {
                $checkedLanguages = old('languages', []);
                $otherLanguageText = old('language_other', '');
            } else {
                $profileLangParts = array_filter(array_map('trim', explode(',', $profile->language ?? '')));
                $checkedLanguages = array_intersect($profileLangParts, $commonLanguages);
                $otherLanguageText = implode(', ', array_diff($profileLangParts, $commonLanguages));
            }
        @endphp
        <div class="sm:col-span-2" x-data="{ other: {{ $otherLanguageText ? 'true' : 'false' }} }">
            <x-input-label :value="__('db.Language(s) Spoken (optional)')" />
            <div class="flex flex-wrap gap-2 mt-1">
                @foreach ($commonLanguages as $lang)
                <label class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1.5 rounded-full border cursor-pointer transition hover:bg-gray-50" style="border-color: #d1d5db">
                    <input type="checkbox" name="languages[]" value="{{ $lang }}" {{ in_array($lang, $checkedLanguages) ? 'checked' : '' }} class="rounded">
                    {{ __('db.' . $lang) }}
                </label>
                @endforeach
                <label class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1.5 rounded-full border cursor-pointer transition hover:bg-gray-50" style="border-color: #d1d5db">
                    <input type="checkbox" x-model="other" class="rounded">
                    {{ __('db.Other') }}
                </label>
            </div>
            <div x-show="other" x-cloak class="mt-2">
                <x-text-input name="language_other" type="text" class="w-full" placeholder="{{ __('db.e.g. Balti, Hindko, Arabic') }}" value="{{ $otherLanguageText }}" />
            </div>
        </div>
    </div>
</x-nikah-section>

<x-nikah-section :title="'4. ' . __('db.About & Partner Preferences')" icon="💬" color="purple">
    <div class="space-y-4">
        <div>
            <x-input-label for="about" :value="__('db.About Yourself')" />
            <textarea id="about" name="about" rows="3" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                placeholder="{{ __('db.Tell us about your personality, values, daily routine, and what makes you, you...') }}"
                title="{{ __('db.This is what other members read first. A few honest sentences go a long way.') }}">{{ old('about', $profile->about) }}</textarea>
        </div>
        <div>
            <x-input-label for="expectations" :value="__('db.What are you looking for in a partner?')" />
            <textarea id="expectations" name="expectations" rows="3" required class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                placeholder="{{ __('db.e.g. Someone practicing, family-oriented, kind-hearted...') }}"
                title="{{ __('db.What qualities matter most to you in a spouse.') }}">{{ old('expectations', $profile->expectations) }}</textarea>
        </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
        <div>
            <x-input-label for="pref_min_age" :value="__('db.Minimum Age') . ' *'" />
            <x-text-input id="pref_min_age" name="pref_min_age" type="number" min="18" max="100" required class="w-full mt-1" :value="old('pref_min_age', $profile->pref_min_age)"
                placeholder="{{ __('db.e.g. 22') }}" />
        </div>
        <div>
            <x-input-label for="pref_max_age" :value="__('db.Maximum Age') . ' *'" />
            <x-text-input id="pref_max_age" name="pref_max_age" type="number" min="18" max="100" required class="w-full mt-1" :value="old('pref_max_age', $profile->pref_max_age)"
                placeholder="{{ __('db.e.g. 30') }}" />
        </div>
        @include('nikah.wizard.partials.pref-multi', [
            'name' => 'pref_sect',
            'label' => __('db.Preferred Sect'),
            'choices' => collect(\App\Support\NikahOptions::SECTS)->mapWithKeys(fn ($v) => [$v => __('db.' . $v)])->all(),
            'stored' => old('pref_sect', $profile->pref_sect),
        ])
        @include('nikah.wizard.partials.pref-multi', [
            'name' => 'pref_marital_status',
            'label' => __('db.Preferred Marital Status'),
            'choices' => collect(\App\Support\NikahOptions::MARITAL_STATUSES)->map(fn ($l) => __('db.' . $l))->all(),
            'stored' => old('pref_marital_status', $profile->pref_marital_status),
        ])
        <div>
            <x-input-label for="pref_city" :value="__('db.Preferred City')" />
            <x-text-input id="pref_city" name="pref_city" class="w-full mt-1" :value="old('pref_city', $profile->pref_city)"
                placeholder="{{ __('db.e.g. Karachi (leave blank for any city)') }}" />
        </div>
        @php $prefEducation = old('pref_education', $profile->pref_education); @endphp
        <div>
            <x-input-label for="pref_education" :value="__('db.Minimum education') . ' *'" />
            <select id="pref_education" name="pref_education" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                <option value="">{{ __('db.-- Select --') }}</option>
                <option value="Any" {{ $prefEducation === 'Any' ? 'selected' : '' }}>{{ __('db.Any') }}</option>
                @foreach (array_diff(\App\Support\NikahOptions::EDUCATION_LEVELS, ['N/A', 'Other']) as $level)
                <option value="{{ $level }}" {{ $prefEducation === $level ? 'selected' : '' }}>{{ __('db.' . $level) }}</option>
                @endforeach
                @if ($prefEducation && $prefEducation !== 'Any' && !in_array($prefEducation, \App\Support\NikahOptions::EDUCATION_LEVELS, true))
                <option value="{{ $prefEducation }}" selected>{{ $prefEducation }}</option>
                @endif
            </select>
        </div>
        <div>
            <x-input-label for="pref_income" :value="__('db.Preferred Income / Business Worth')" />
            <x-text-input id="pref_income" name="pref_income" class="w-full mt-1" :value="old('pref_income', $profile->pref_income)"
                placeholder="{{ __('db.e.g. PKR 150,000+ monthly (leave blank for any)') }}" />
        </div>
        <div class="sm:col-span-2">
            <x-input-label for="pref_other" :value="__('db.Other Preferences')" />
            <textarea id="pref_other" name="pref_other" rows="2" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                placeholder="{{ __('db.Anything else you\'re looking for in a partner') }}">{{ old('pref_other', $profile->pref_other) }}</textarea>
        </div>
    </div>
</x-nikah-section>

<x-nikah-section :title="'5. ' . __('db.Photo & Visibility')" icon="🪪" color="rose" :description="__('db.Your CNIC is private and never shown publicly.')">
    <div>
        @if ($profile->cnic_number)
        <div class="bg-white border border-rose-200 rounded-lg p-4 text-sm text-gray-600">
            <p class="font-medium text-gray-700 mb-1">🔒 {{ __('db.CNIC Verification Submitted') }}</p>
            <p>{{ __('db.CNIC Number') }}: {{ $profile->cnic_number }}</p>
            <p class="mt-1">{{ __('db.Your CNIC details are locked and cannot be changed here. If you need to update your CNIC, please contact support.') }}</p>
        </div>
        @else
        <div>
            <x-input-label for="cnic_number" :value="__('db.CNIC Number (Optional)')" />
            <x-text-input id="cnic_number" name="cnic_number" type="text" class="w-full mt-1" :value="old('cnic_number')"
                placeholder="{{ __('db.e.g. 12345-1234567-1') }}" title="{{ __('db.Your 13-digit CNIC number, exactly as printed on your card.') }}" />
            <p class="text-xs text-gray-400 mt-1">{{ __('db.Must be unique. One CNIC can only be used for one profile.') }}</p>
        </div>
        @endif
    </div>
    <hr class="mt-4 border-rose-200">
    <div class="mt-4">
        <x-input-label for="photo" :value="__('db.Your Nikah Profile Photo, shown to a match only after mutual interest is accepted, and never shown publicly')" />
        <input id="photo" name="photo" type="file" accept="image/*" class="w-full mt-1"
            title="{{ __('db.A clear, recent photo of yourself, kept private and only shown after mutual interest is accepted.') }}" />
        @if ($profile->photo)
        <p class="text-xs text-gray-400 mt-1">{{ __('db.Leave blank to keep your current photo.') }}</p>
        @endif
    </div>
    <div class="mt-4 flex items-center gap-2">
        <input type="checkbox" id="allow_photo_sharing" name="allow_photo_sharing" value="1" {{ old('allow_photo_sharing', $profile->allow_photo_sharing) ? 'checked' : '' }} class="rounded"
            title="{{ __('db.Your photo is never shown in search. With this on, the person you send interest to can see it while deciding, and a match can see it once interest is accepted.') }}">
        <x-input-label for="allow_photo_sharing" :value="__('db.Show my photo to people I send interest to, and to matches after interest is accepted')" />
    </div>
    <div class="mt-4">
        @php $vis = old('visibility', $profile->visibility); @endphp
        <x-input-label for="visibility" :value="__('db.Profile Visibility')" />
        <select id="visibility" name="visibility" required class="border-gray-300 rounded-md shadow-sm w-full mt-1"
            title="{{ __('db.You can change this anytime.') }}">
            <option value="public" {{ $vis === 'public' ? 'selected' : '' }}>{{ __('db.Anyone can find me (shows in search, and in Google results)') }}</option>
            <option value="members_only" {{ $vis === 'members_only' ? 'selected' : '' }}>{{ __('db.Sallaamti members only (shows in search, but not on Google)') }}</option>
            <option value="matchmaker_assisted" {{ $vis === 'matchmaker_assisted' ? 'selected' : '' }}>{{ __('db.Only my Nikah Counselor can find me (hidden from everyone browsing, a Nikah Counselor can still suggest me)') }}</option>
            <option value="confidential" {{ $vis === 'confidential' ? 'selected' : '' }}>{{ __('db.Nobody can find me by searching (fully hidden: only someone who already knows my exact profile, like a Nikah Counselor you\'ve spoken to, can work with it)') }}</option>
        </select>
        <p class="text-xs text-gray-400 mt-1">{{ __('db.Whatever you choose, a link you personally share always shows your profile to whoever opens it.') }}</p>
    </div>
</x-nikah-section>

