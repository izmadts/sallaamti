<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('db.Create Your Nikah Profile') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">

                <x-wizard-progress :steps="$steps" :titles="$stepTitles" :current="$step" />

                @unless (auth()->user()->guardian_user_id)
                <a href="{{ route('family.index') }}" class="mb-4 flex items-center justify-between gap-3 rounded-xl p-3 text-sm bg-amber-50 border border-amber-200 text-amber-900 transition hover:-translate-y-0.5">
                    <span>👨‍👩‍👧 {{ __('db.Making this profile for your son or daughter? Give them their own account.') }}</span>
                    <span class="font-semibold whitespace-nowrap">{{ __('db.Son / Daughter Profiles') }} →</span>
                </a>
                @endunless

                @if ($errors->any())
                <div class="mb-4 p-4 bg-red-50 text-red-700 rounded">
                    <ul class="list-disc list-inside text-sm">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <form method="POST" action="{{ route('nikah.create.step.save', 'basic') }}" class="space-y-6">
                    @csrf

                    @php
                        $ms = old('marital_status', $data['marital_status'] ?? 'never_married');
                        $hasKidsRaw = old('has_children', $data['has_children'] ?? null);
                        $hasKids = $hasKidsRaw === null || $hasKidsRaw === '' ? '' : ($hasKidsRaw ? '1' : '0');
                        $livingVal = old('living_situation', $data['living_situation'] ?? '');
                    @endphp
                    <x-nikah-section :title="__('db.Basic Information')" icon="🧍" color="blue">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-data="{ maritalStatus: '{{ $ms }}', hasChildren: '{{ $hasKids }}' }">
                            <div>
                                <x-input-label for="date_of_birth" :value="__('db.Date of Birth')" />
                                <x-text-input id="date_of_birth" name="date_of_birth" type="date" class="w-full mt-1"
                                    :value="old('date_of_birth', $data['date_of_birth'] ?? '')" required
                                    max="{{ now()->subYears(18)->toDateString() }}" min="{{ now()->subYears(100)->toDateString() }}"
                                    title="{{ __('db.You must be at least 18 years old to create a Nikah profile.') }}" />
                            </div>
                            <div>
                                <x-input-label for="gender" :value="__('db.Gender')" />
                                @if ($accountGender)
                                    {{-- Already on the account: shown, not asked again (owner, 12 Dec 2026). --}}
                                    <div id="gender" class="mt-1 px-3 py-2 rounded-md bg-gray-50 border border-gray-200 text-gray-800">
                                        {{ $accountGender === 'female' ? __('db.Female') : __('db.Male') }}
                                    </div>
                                    <p class="text-xs text-gray-400 mt-1">{{ __('db.Taken from your account. You can change it in your account profile.') }}</p>
                                @else
                                    @php $genderVal = old('gender', ''); @endphp
                                    <select id="gender" name="gender" required class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                                        title="{{ __('db.Matching is opposite-gender, so this decides whose profiles you\'ll see.') }}">
                                        <option value="">{{ __('db.Select') }}</option>
                                        <option value="male" {{ $genderVal === 'male' ? 'selected' : '' }}>{{ __('db.Male') }}</option>
                                        <option value="female" {{ $genderVal === 'female' ? 'selected' : '' }}>{{ __('db.Female') }}</option>
                                    </select>
                                    <p class="text-xs text-gray-400 mt-1">{{ __('db.This also updates your account profile, used for opposite-gender matching.') }}</p>
                                @endif
                            </div>
                            @include('nikah.wizard.partials.height-field', ['heightValue' => old('height', $data['height'] ?? ''), 'heightOther' => old('height_other', '')])
                            <div>
                                <x-input-label for="marital_status" :value="__('db.Marital Status')" />
                                <select id="marital_status" name="marital_status" required x-model="maritalStatus" class="border-gray-300 rounded-md shadow-sm w-full mt-1"
                                    title="{{ __('db.Please be honest. This matters for compatibility and is checked against your CNIC where relevant.') }}">
                                    @foreach (\App\Support\NikahOptions::MARITAL_STATUSES as $val => $label)
                                    <option value="{{ $val }}" {{ $ms === $val ? 'selected' : '' }}>{{ __('db.' . $label) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div x-show="@js(\App\Support\NikahOptions::FAMILY_DETAIL_STATUSES).includes(maritalStatus)" x-cloak>
                                <x-input-label for="has_children" :value="__('db.Do You Have Children?')" />
                                <select id="has_children" name="has_children" x-model="hasChildren" x-bind:required="@js(\App\Support\NikahOptions::FAMILY_DETAIL_STATUSES).includes(maritalStatus)" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                    <option value="">{{ __('db.Select') }}</option>
                                    <option value="1" {{ $hasKids === '1' ? 'selected' : '' }}>{{ __('db.Yes') }}</option>
                                    <option value="0" {{ $hasKids === '0' ? 'selected' : '' }}>{{ __('db.No') }}</option>
                                </select>
                            </div>
                            <div x-show="@js(\App\Support\NikahOptions::FAMILY_DETAIL_STATUSES).includes(maritalStatus) && hasChildren === '1'" x-cloak>
                                <x-input-label for="children_count" :value="__('db.Number of Children')" />
                                <x-text-input id="children_count" name="children_count" type="number" min="1" max="20" class="w-full mt-1"
                                    :value="old('children_count', $data['children_count'] ?? '')" />
                            </div>
                            <div x-show="@js(\App\Support\NikahOptions::FAMILY_DETAIL_STATUSES).includes(maritalStatus)" x-cloak>
                                <x-input-label for="living_situation" :value="__('db.Who Do You Currently Live With?')" />
                                <select id="living_situation" name="living_situation" x-bind:required="@js(\App\Support\NikahOptions::FAMILY_DETAIL_STATUSES).includes(maritalStatus)" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                    <option value="">{{ __('db.Select') }}</option>
                                    <option value="alone" {{ $livingVal === 'alone' ? 'selected' : '' }}>{{ __('db.Alone') }}</option>
                                    <option value="with_mother" {{ $livingVal === 'with_mother' ? 'selected' : '' }}>{{ __('db.With Mother') }}</option>
                                    <option value="with_father" {{ $livingVal === 'with_father' ? 'selected' : '' }}>{{ __('db.With Father') }}</option>
                                    <option value="with_maternal_grandparents" {{ $livingVal === 'with_maternal_grandparents' ? 'selected' : '' }}>{{ __('db.With Maternal Grandparents') }}</option>
                                    <option value="with_paternal_grandparents" {{ $livingVal === 'with_paternal_grandparents' ? 'selected' : '' }}>{{ __('db.With Paternal Grandparents') }}</option>
                                    <option value="with_children" {{ $livingVal === 'with_children' ? 'selected' : '' }}>{{ __('db.With My Children') }}</option>
                                    <option value="other" {{ $livingVal === 'other' ? 'selected' : '' }}>{{ __('db.Other') }}</option>
                                </select>
                            </div>
                            <x-country-state-city-fields
                                :country-value="old('country', $data['country'] ?? 'Pakistan')"
                                :state-value="old('state', $data['state'] ?? '')"
                                :city-value="old('city', $data['city'] ?? '')"
                                :country-required="true"
                                :state-required="true"
                                :city-required="true"
                                :all-states="$countryStates" />
                            <div>
                                <x-input-label for="address" :value="__('db.Address')" />
                                <x-text-input id="address" name="address" type="text" class="w-full mt-1" :value="old('address', $data['address'] ?? '')"
                                    placeholder="{{ __('db.Street / area (optional)') }}" title="{{ __('db.Your street address or area, optional, never shown to other members.') }}" />
                            </div>
                        </div>
                    </x-nikah-section>

                    <div class="flex justify-end">
                        <x-primary-button>{{ __('db.Next: Deen & Education') }} →</x-primary-button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
