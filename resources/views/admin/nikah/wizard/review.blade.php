<x-dynamic-component :component="$routePrefix === 'matchmaker' ? 'matchmaker-layout' : 'admin-layout'">
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route($routePrefix === 'matchmaker' ? 'matchmaker.nikah.index' : 'admin.nikah.verifications') }}" class="text-gray-400 hover:text-gray-600">Nikah Profiles</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">Create Profile</span>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">

                <x-wizard-progress :steps="$steps" :titles="$stepTitles" current="payment" />

                @if ($errors->any())
                <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg">
                    <p class="font-medium text-sm mb-1">Please fix the following:</p>
                    <ul class="list-disc list-inside text-sm">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <p class="text-sm text-gray-500 mb-6">Please review the profile details before creating the account.</p>

                <div class="space-y-4">
                    <div class="border rounded-lg p-4 flex justify-between items-start">
                        <div>
                            <p class="text-xs text-gray-400">Login Account</p>
                            <p class="text-sm text-gray-800 font-medium">{{ $data['name'] }} — {{ ucfirst($data['gender']) }}</p>
                            <p class="text-sm text-gray-600">{{ $data['identifier'] }}</p>
                        </div>
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', 'account') }}" class="text-xs text-teal-700 hover:underline">Edit</a>
                    </div>

                    <div class="border rounded-lg p-4 flex justify-between items-start">
                        <div>
                            <p class="text-xs text-gray-400">Basic Info</p>
                            <p class="text-sm text-gray-800">Age: {{ !empty($data['date_of_birth']) ? \Illuminate\Support\Carbon::parse($data['date_of_birth'])->age : '—' }} @if (!empty($data['height'])) &middot; Height: {{ \App\Support\NikahOptions::heightLabel($data['height']) }} @endif</p>
                            <p class="text-sm text-gray-800">{{ \App\Support\NikahOptions::MARITAL_STATUSES[$data['marital_status']] ?? ucfirst(str_replace('_', ' ', $data['marital_status'])) }}</p>
                            <p class="text-sm text-gray-600">{{ $data['city'] ?? '' }}, {{ !empty($data['state']) ? $data['state'] . ', ' : '' }}{{ $data['country'] ?? '' }}</p>
                            @if (!empty($data['address']))
                            <p class="text-sm text-gray-600">{{ $data['address'] }}</p>
                            @endif
                        </div>
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', 'basic') }}" class="text-xs text-teal-700 hover:underline">Edit</a>
                    </div>

                    <div class="border rounded-lg p-4 flex justify-between items-start">
                        <div>
                            <p class="text-xs text-gray-400">Deen & Education</p>
                            <p class="text-sm text-gray-800">{{ $data['sect'] ?? 'Sect not specified' }}</p>
                            <p class="text-sm text-gray-600">{{ collect([
                                !empty($data['prayer_frequency']) ? 'Prayer: ' . ucfirst($data['prayer_frequency']) : null,
                                !empty($data['hijab_or_beard']) ? 'Hijab/Beard: ' . ucfirst($data['hijab_or_beard']) : null,
                                !empty($data['smokes']) ? 'Smokes: ' . ucfirst($data['smokes']) : null,
                                !empty($data['diet']) ? 'Diet: ' . ucfirst(str_replace('_', ' ', $data['diet'])) : null,
                            ])->filter()->implode(' · ') }}</p>
                            @if (!empty($data['education']) || !empty($data['profession']))
                            <p class="text-sm text-gray-600">{{ $data['education'] ?? '' }}{{ !empty($data['education']) && !empty($data['profession']) ? ' — ' : '' }}{{ $data['profession'] ?? '' }}</p>
                            @endif
                        </div>
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', 'deen') }}" class="text-xs text-teal-700 hover:underline">Edit</a>
                    </div>

                    <div class="border rounded-lg p-4 flex justify-between items-start">
                        <div>
                            <p class="text-xs text-gray-400">Family & Guardian (Sarparast Family)</p>
                            <p class="text-sm text-gray-800">Guardian (Sarparast Family): {{ $data['guardian_name'] }}{{ !empty($data['guardian_contact']) ? ' (' . $data['guardian_contact'] . ')' : '' }}</p>
                            @if (empty($data['guardian_contact']))
                            <p class="text-xs text-amber-600">⚠ No guardian contact number yet — add it later from the profile's Edit action.</p>
                            @endif
                            @if (!empty($data['guardian_relation']))
                            <p class="text-sm text-gray-600">Guardian's relation to client: {{ $data['guardian_relation'] }}</p>
                            @endif
                            @if (!empty($data['family_type']) || !empty($data['caste']))
                            <p class="text-sm text-gray-600">{{ collect([$data['family_type'] ?? null, $data['caste'] ?? null])->filter()->implode(' · ') }}</p>
                            @endif
                            @if (!empty($data['language']))
                            <p class="text-sm text-gray-600">Languages: {{ $data['language'] }}</p>
                            @endif
                        </div>
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', 'family') }}" class="text-xs text-teal-700 hover:underline">Edit</a>
                    </div>

                    <div class="border rounded-lg p-4 flex justify-between items-start">
                        <div>
                            <p class="text-xs text-gray-400">About</p>
                            <p class="text-sm text-gray-600 italic">{{ $data['about'] ?? '—' }}</p>
                            @if (!empty($data['expectations']))
                            <p class="text-sm text-gray-600 mt-1">Looking for: {{ $data['expectations'] }}</p>
                            @else
                            <p class="text-xs text-amber-600 mt-1">⚠ No "Looking For" answer yet — add it later from the profile's Edit action.</p>
                            @endif
                            @php
                                $prefSummary = collect([
                                    (!empty($data['pref_min_age']) || !empty($data['pref_max_age'])) ? 'Age: ' . ($data['pref_min_age'] ?? '—') . '–' . ($data['pref_max_age'] ?? '—') : null,
                                    !empty($data['pref_city']) ? 'City: ' . $data['pref_city'] : null,
                                    !empty($data['pref_sect']) ? 'Sect: ' . \App\Support\NikahOptions::prefLabel($data['pref_sect']) : null,
                                    !empty($data['pref_education']) ? 'Education: ' . $data['pref_education'] : null,
                                    !empty($data['pref_marital_status']) ? 'Marital status: ' . \App\Support\NikahOptions::prefLabel($data['pref_marital_status'], true) : null,
                                    !empty($data['pref_income']) ? 'Income: ' . $data['pref_income'] : null,
                                    !empty($data['pref_other']) ? 'Other: ' . $data['pref_other'] : null,
                                ])->filter();
                            @endphp
                            @if ($prefSummary->isNotEmpty())
                            <p class="text-sm text-gray-600 mt-1">Preferences — {{ $prefSummary->implode(' · ') }}</p>
                            @endif
                        </div>
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', 'about') }}" class="text-xs text-teal-700 hover:underline">Edit</a>
                    </div>

                    <div class="border rounded-lg p-4 flex justify-between items-start">
                        <div>
                            <p class="text-xs text-gray-400">Verification & Visibility</p>
                            <p class="text-sm text-blue-700">📱 The client can finish any remaining details (including their CNIC and photo) themselves by downloading the app and logging in with the temporary password you'll set on the next page.</p>
                            <p class="text-sm text-gray-600">Visibility: {{ match($data['visibility'] ?? null) {
                                'public' => 'Public',
                                'members_only' => 'Members Only',
                                'matchmaker_assisted' => 'Matchmaker-Assisted Only',
                                'confidential' => 'Confidential',
                                default => '—',
                            } }}</p>
                        </div>
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', 'about') }}" class="text-xs text-teal-700 hover:underline">Edit</a>
                    </div>

                    @if (in_array('payment', $steps, true))
                    <div class="border rounded-lg p-4 flex justify-between items-start">
                        <div>
                            <p class="text-xs text-gray-400">Payment</p>
                            @if (!empty($data['payment_screenshot']))
                            <p class="text-sm text-gray-800">✓ Receipt uploaded — {{ $data['payment_method'] === 'jazzcash' ? 'JazzCash' : 'Bank Transfer' }}</p>
                            @if (!empty($data['payment_reference']))
                            <p class="text-sm text-gray-600">Reference: {{ $data['payment_reference'] }}</p>
                            @endif
                            <p class="text-xs text-gray-500 mt-1">Will be submitted for admin review along with the profile.</p>
                            @else
                            <p class="text-sm text-gray-600">Not collected yet — the client can pay later, or submit it from this profile's page afterward.</p>
                            @endif
                        </div>
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', 'payment') }}" class="text-xs text-teal-700 hover:underline">Edit</a>
                    </div>
                    @else
                    {{-- Counselor route with the fee screens locked (services.nikah.nc_collects_verification_fee). --}}
                    <div class="border rounded-lg p-4 bg-amber-50">
                        <p class="text-xs text-gray-400">{{ __('db.Verification fee') }}</p>
                        <p class="text-sm text-gray-700">{{ __('db.Customer service will call the client to verify them and take the verification fee.') }}</p>
                    </div>
                    @endif
                </div>

                <form method="POST" action="{{ route($routePrefix . '.nikah.profiles.create.finalize') }}" class="mt-6">
                    @csrf
                    <div class="flex justify-between">
                        <a href="{{ route($routePrefix . '.nikah.profiles.create.step', last($steps)) }}" class="btn-base text-gray-600 border border-gray-300 px-4 py-2 rounded-md hover:bg-gray-50">← Back</a>
                        <x-primary-button>Create Profile & Account</x-primary-button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-dynamic-component>
