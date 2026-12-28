<x-matchmaker-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('matchmaker.clients.index') }}" class="text-gray-400 hover:text-gray-600">{{ __('db.My Clients') }}</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">{{ $lead->name }}</span>
        </div>
    </x-slot>

    @php
        $journey = \App\Support\LeadJourney::forLead($lead);
        $currentStageKey = \App\Support\LeadJourney::currentStage($lead);
        $nextActionText = \App\Support\LeadJourney::nextActionText($lead);
        // Open on the tab of the step that's next (STAGES has no 'tab' key,
        // so this always opened on Overview before).
        $startTab = collect($journey)->firstWhere('key', $currentStageKey)['tab'] ?? 'overview';
        // A profile search reloads the page: land back on the Shortlist tab,
        // where its results are, not on whichever step is next.
        if (request()->hasAny(['search_city', 'search_gender', 'search_sect'])) {
            $startTab = 'shortlist';
        }
        $verificationState = \App\Support\NcClientState::verificationState($lead);
    @endphp

    <div class="max-w-6xl mx-auto space-y-6" x-data="{ tab: @js($startTab) }">

        {{-- Owner, 28 Nov 2026: same strong marker as the NC app — a client
             customer service hasn't verified yet is not worked. --}}
        {{-- Customer service gets the Verify panel instead of the "ask customer service" banner (audit CS1/CS2, 25 Dec 2026). --}}
        @if (\App\Support\CustomerService::isCsr(auth()->user()) && $lead->nikahProfile)
            @include('matchmaker.customer-service._panel', ['profile' => $lead->nikahProfile])
        @elseif ($verificationState !== 'verified' && !$canManageTeam && !\App\Support\CustomerService::isCsr(auth()->user()))
        <div class="rounded-xl p-4 shadow-sm flex flex-wrap items-center justify-between gap-3 text-white" style="background: {{ $verificationState === 'rejected' ? '#dc2626' : '#d97706' }};">
            <div>
                <p class="font-bold">
                    @if ($verificationState === 'not_registered') ⏳ {{ __('db.Not registered yet') }}
                    @elseif ($verificationState === 'rejected') ⛔ {{ __('db.Verification rejected') }}
                    @else ⏳ {{ __('db.Verification pending') }}
                    @endif
                </p>
                <p class="text-sm text-white/90">{{ __("db.Don't work this client yet (no shortlist, no proposals). Customer service verifies them first.") }}</p>
            </div>
            <a href="{{ whatsapp_link(__('db.Assalamu Alaikum, I am Nikah Counselor :counselor. Please verify my client :client.', ['counselor' => auth()->user()->name, 'client' => $lead->name])) }}" target="_blank" rel="noopener"
                class="inline-flex items-center gap-2 bg-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm hover:-translate-y-0.5 transition" style="color: #15803d;">
                💬 {{ __('db.Message customer service') }}
            </a>
        </div>
        @endif


        {{-- Header card --}}
        <div class="bg-white rounded-xl shadow-sm p-6 flex flex-wrap justify-between items-start gap-4">
            <div>
                <h2 class="text-xl font-bold text-gray-800">{{ $lead->name }}</h2>
                <p class="text-sm text-gray-500">@if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else{{ __('db.— no phone —') }}@endif · {{ $lead->email ?: __('db.— no email —') }}</p>
                <span class="inline-block mt-2 text-xs px-2 py-0.5 rounded-full font-semibold" style="{{ \App\Models\Lead::statusStyle($lead->status) }}">
                                    {{ \App\Models\Lead::statusLabel($lead->status, true) }}
                </span>
                <x-lead-close-status :lead="$lead" :full="true" />
                {{-- Owner, 29 Dec 2026: the same facts as the admin's lead page. --}}
                <x-lead-stage :lead="$lead" class="mt-2" :actions="false" />
                <x-lead-facts :lead="$lead" class="mt-2" />
                <p class="mt-1 text-xs text-gray-500">
                    {{ __('db.Lead for') }}: <span class="font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::interestStyle($lead->interest) }}">{{ \App\Models\Lead::interestLabel($lead->interest) }}</span>
                    · {{ __('db.Looking for') }}: {{ $lead->looking_for ? str_replace('_', ' ', $lead->looking_for) : __('db.Unknown') }}
                    · {{ __('db.Counselor') }}: {{ $lead->assignedTo?->name ?? __('db.Unassigned') }}
                </p>
            </div>
            <div class="flex gap-2">
                @if ($lead->isConverted())
                <a href="{{ route(auth()->user()->can('nikah.view') ? 'admin.nikah.show' : 'matchmaker.nikah.show', $lead->nikah_profile_id) }}" class="text-sm font-semibold px-3 py-2 rounded-lg text-white hover:opacity-90" style="background: var(--mm-plum);">{{ __('db.View Nikah Profile') }} →</a>
                <a href="{{ route('matchmaker.clients.profile.edit', $lead) }}" class="text-sm font-semibold px-3 py-2 rounded-lg border-2 hover:bg-pink-50" style="border-color: var(--mm-plum); color: var(--mm-plum);">✏️ {{ __('db.Edit profile') }}</a>
                @else
                <form method="POST" action="{{ route('matchmaker.clients.convert', $lead) }}">
                    @csrf
                    <button class="text-sm font-semibold px-3 py-2 rounded-lg text-white hover:opacity-90" style="background: #be185d"
                        onclick="return confirm({{ Js::from(__('db.Start registering :name as a real Sallaamti account? You\'ll continue in the walk-in wizard with their details pre-filled.', ['name' => $lead->name])) }})">
                        {{ __('db.Convert to Registered Profile') }} →
                    </button>
                </form>
                @endif
            </div>
        </div>

        {{-- Journey stepper — same 7 steps documented in the Nikah Counselor
             Guide, made visible instead of something you have to already
             know. Clicking a step jumps straight to its tab. --}}
        <div class="bg-white rounded-xl shadow-sm p-5">
            <div class="flex items-center justify-between overflow-x-auto pb-1">
                @foreach ($journey as $i => $stage)
                <div class="flex items-center {{ $i < count($journey) - 1 ? 'flex-1' : '' }}">
                    <button type="button" @click="tab = '{{ $stage['tab'] }}'" class="flex flex-col items-center gap-1 shrink-0 group">
                        <span class="w-8 h-8 rounded-full flex items-center justify-center text-sm font-semibold border-2 transition
                            {{ $stage['done'] ? 'text-white' : ($stage['key'] === $currentStageKey ? 'bg-white' : 'bg-gray-50 border-gray-200 text-gray-300') }}"
                            style="{{ $stage['done'] ? 'background: var(--mm-plum); border-color: var(--mm-plum);' : ($stage['key'] === $currentStageKey ? 'border-color: var(--mm-plum); color: var(--mm-plum);' : '') }}">
                            {{ $stage['done'] ? '✓' : $stage['icon'] }}
                        </span>
                        <span class="text-[11px] font-medium text-center leading-tight w-16 {{ $stage['key'] === $currentStageKey ? 'text-gray-800' : 'text-gray-400' }} group-hover:text-gray-700">
                            {{ $stage['label'] }}
                        </span>
                    </button>
                    @if ($i < count($journey) - 1)
                    <div class="flex-1 h-0.5 mx-1 {{ $stage['done'] ? '' : 'bg-gray-100' }}" style="{{ $stage['done'] ? 'background: var(--mm-plum);' : '' }}"></div>
                    @endif
                </div>
                @endforeach
            </div>
            @if ($nextActionText)
            <div class="mt-4 pt-4 border-t flex items-center gap-2 text-sm">
                <span class="font-semibold" style="color: var(--mm-plum);">{{ __('db.Next:') }}</span>
                <span class="text-gray-600">{{ __('db.' . $nextActionText) }}</span>
            </div>
            @else
            <div class="mt-4 pt-4 border-t text-sm text-green-700">
                🎉 {{ __('db.Every step is done for this client.') }}
            </div>
            @endif
        </div>

        {{-- Tabs --}}
        <div class="bg-white rounded-xl shadow-sm">
            <div class="flex flex-wrap border-b overflow-x-auto">
                <button @click="tab = 'overview'" :class="tab === 'overview' ? 'border-b-2 font-semibold' : 'text-gray-500'" style="border-color: var(--mm-plum);" class="px-4 py-3 text-sm whitespace-nowrap">{{ __('db.Overview') }}</button>
                <button @click="tab = 'requirements'" :class="tab === 'requirements' ? 'border-b-2 font-semibold' : 'text-gray-500'" style="border-color: var(--mm-plum);" class="px-4 py-3 text-sm whitespace-nowrap">{{ __('db.Requirements') }}</button>
                <button @click="tab = 'shortlist'" :class="tab === 'shortlist' ? 'border-b-2 font-semibold' : 'text-gray-500'" style="border-color: var(--mm-plum);" class="px-4 py-3 text-sm whitespace-nowrap">{{ __('db.Shortlist (:count)', ['count' => $lead->shortlistItems->count()]) }}</button>
                <button @click="tab = 'batches'" :class="tab === 'batches' ? 'border-b-2 font-semibold' : 'text-gray-500'" style="border-color: var(--mm-plum);" class="px-4 py-3 text-sm whitespace-nowrap">{{ __('db.Proposals (:count)', ['count' => $lead->proposalBatches->count()]) }}</button>
                <button @click="tab = 'timeline'" :class="tab === 'timeline' ? 'border-b-2 font-semibold' : 'text-gray-500'" style="border-color: var(--mm-plum);" class="px-4 py-3 text-sm whitespace-nowrap">{{ __('db.Timeline (:count)', ['count' => $lead->timelineEvents->count()]) }}</button>
            </div>

            {{-- === OVERVIEW === --}}
            <div x-show="tab === 'overview'" class="p-6 space-y-4">
                @if ($lead->isConverted() && $lead->nikahProfile)
                <x-admin-profile-summary :profile="$lead->nikahProfile" :actions="auth()->user()->can('nikah.view')" />
                @endif
                @unless ($lead->isConverted())
                @foreach ($profileSuggestions as $sg)
                    @php $sp = $sg['profile']; @endphp
                    <div class="p-3 bg-teal-50 border border-teal-200 rounded-lg flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm text-teal-900">🔎 {{ __('db.Found their profile') }}: <strong>#{{ $sp->id }} · {{ $sp->user?->name ?? '—' }}</strong> <span class="text-xs">({{ $sg['why'] }})</span></p>
                        <form method="POST" action="{{ route('matchmaker.clients.link-profile', $lead) }}">
                            @csrf
                            <input type="hidden" name="nikah_profile_id" value="{{ $sp->id }}">
                            <button class="text-xs font-semibold text-white px-3 py-1.5 rounded-lg" style="background: var(--mm-plum);">🔗 {{ __('db.Link this profile') }}</button>
                        </form>
                    </div>
                @endforeach
                <div class="p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800">
                    {{ __('db.Not registered yet. Already have a profile for them (started separately)?') }}
                    <form method="POST" action="{{ route('matchmaker.clients.link-profile', $lead) }}" class="inline-flex items-center gap-2 mt-1">
                        @csrf
                        <input type="number" name="nikah_profile_id" placeholder="{{ __('db.Profile ID') }}" class="border-gray-300 rounded text-xs w-24 py-1" required>
                        <button class="text-xs text-white px-2 py-1 rounded" style="background: var(--mm-plum);">{{ __('db.Link it') }}</button>
                    </form>
                </div>
                @endunless

                <x-duplicate-lead />

                <form method="POST" action="{{ route('matchmaker.clients.update', $lead) }}" class="space-y-4"
                    x-data="{ status: @js(old('status', $lead->status)), current: @js($lead->status), closing: @js(\App\Support\LeadGuard::CLOSING_STATUSES), needsApproval: @js(!\App\Support\LeadGuard::trusted($lead)) }">
                    @csrf
                    @method('PUT')
                    @php
                        // Owner, 25 Dec 2026: a counselor can't change the name, phone,
                        // email or source the lead came in with (App\Support\LeadIdentityLock).
                        $identityLocks = \App\Support\LeadIdentityLock::locksFor($lead);
                        $lockedField = fn (string $f) => $identityLocks && filled($lead->{$f});
                    @endphp
                    @if ($identityLocks && ($lockedField('name') || $lockedField('phone') || $lockedField('email')))
                    <p class="text-xs rounded-lg px-3 py-2 bg-amber-50 text-amber-800">🔒 {{ __('db.The client\'s name, phone, email and lead source come from the office record and cannot be changed here. If something is wrong, ask the admin. An empty one you can fill.') }}</p>
                    @endif
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="name" :value="__('db.Name')" />
                            @if ($lockedField('name'))
                            <x-text-input id="name" name="name" type="text" readonly class="w-full mt-1 bg-gray-100 text-gray-600 cursor-not-allowed" :value="$lead->name" required />
                            @else
                            <x-text-input id="name" name="name" type="text" class="w-full mt-1" :value="old('name', $lead->name)" required />
                            @endif
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="status" :value="__('db.Status')" />
                            <select id="status" name="status" required x-model="status" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                @foreach (\App\Models\Lead::statusOptions(true) as $value => $label)
                                @if (in_array($value, $formStatuses, true))
                                <option value="{{ $value }}" {{ old('status', $lead->status) === $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endif
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('status')" class="mt-1" />
                        </div>
                    </div>
                    {{-- Owner, 25 Dec 2026: a counselor's close needs a reason and the admin's OK. --}}
                    <div x-show="needsApproval && closing.includes(status) && status !== current" x-cloak class="rounded-lg p-3 bg-amber-50 text-amber-800 text-sm space-y-1">
                        <p class="font-semibold">🔒 {{ __('db.Closing needs the admin\'s approval. Write why (at least 10 letters); the admin may call the client to check.') }}</p>
                        <x-close-reason-picks />
                        <textarea x-ref="reason" name="close_reason" rows="2" maxlength="1000" class="border-gray-300 rounded-md shadow-sm w-full text-gray-800" placeholder="{{ __('db.Why should this lead be closed?') }}">{{ old('close_reason') }}</textarea>
                        <x-input-error :messages="$errors->get('close_reason')" class="mt-1" />
                    </div>
                    @if ($canManageTeam)
                    <div>
                        <x-input-label for="assigned_to" :value="__('db.Assigned To')" />
                        @if ($lockedToCreator)
                        <div class="border border-gray-200 bg-gray-50 rounded-md shadow-sm w-full mt-1 px-3 py-2 text-sm text-gray-700">
                            {{ $lead->createdBy?->name ?? __('db.Unknown') }}
                        </div>
                        <p class="text-xs text-gray-400 mt-1">{{ __("db.Locked — this lead was created by this counselor, so it can't be reassigned to anyone else.") }}</p>
                        @else
                        <select id="assigned_to" name="assigned_to" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                            @foreach ($matchmakers as $mm)
                            <option value="{{ $mm->id }}" {{ (int) $lead->assigned_to === (int) $mm->id ? 'selected' : '' }}>{{ $mm->name }}</option>
                            @endforeach
                        </select>
                        @endif
                    </div>
                    @endif
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="phone" :value="__('db.Phone / WhatsApp')" />
                            @if ($lockedField('phone'))
                            {{-- Not sent back: the office number stays as it is (LeadIdentityLock). --}}
                            <div class="border border-gray-200 bg-gray-100 text-gray-600 rounded-md w-full mt-1 px-3 py-2 text-sm">🔒 <x-phone-actions :phone="$lead->phone" :lead="$lead" /></div>
                            @else
                            <x-text-input id="phone" name="phone" type="text" class="w-full mt-1" :value="old('phone', $lead->phone)" />
                            @endif
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="email" :value="__('db.Email')" />
                            @if ($lockedField('email'))
                            <x-text-input id="email" name="email" type="email" readonly class="w-full mt-1 bg-gray-100 text-gray-600 cursor-not-allowed" :value="$lead->email" />
                            @else
                            <x-text-input id="email" name="email" type="email" class="w-full mt-1" :value="old('email', $lead->email)" />
                            @endif
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                    </div>
                    <div>
                        @if ($lockedField('city'))
                        <x-input-label :value="__('db.City')" />
                        <div class="border border-gray-200 bg-gray-100 text-gray-600 rounded-md w-full mt-1 px-3 py-2 text-sm">🔒 {{ $lead->city }}</div>
                        @else
                        <x-lead-city-field :value="old('city', $lead->city)" :label="__('db.City')" />
                        @endif
                        <x-input-error :messages="$errors->get('city')" class="mt-1" />
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="gender" :value="__('db.Gender')" />
                            @if ($lockedField('gender'))
                            <div class="border border-gray-200 bg-gray-100 text-gray-600 rounded-md w-full mt-1 px-3 py-2 text-sm">🔒 {{ $lead->gender === 'male' ? __('db.Male') : __('db.Female') }}</div>
                            @else
                            <select id="gender" name="gender" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                <option value="">{{ __('db.Unknown') }}</option>
                                <option value="male" {{ old('gender', $lead->gender) === 'male' ? 'selected' : '' }}>{{ __('db.Male') }}</option>
                                <option value="female" {{ old('gender', $lead->gender) === 'female' ? 'selected' : '' }}>{{ __('db.Female') }}</option>
                            </select>
                            @endif
                            <x-input-error :messages="$errors->get('gender')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="source" :value="__('db.Source')" />
                            @php
                                $sourceOptions = ['facebook' => __('db.Facebook'), 'instagram' => __('db.Instagram'), 'whatsapp' => __('db.WhatsApp'), 'website' => __('db.Website'), 'phone' => __('db.Phone'), 'referral' => __('db.Referral'), 'manual' => __('db.Manual'), 'other' => __('db.Other')];
                            @endphp
                            @if ($lockedField('source'))
                            {{-- A disabled select is not submitted, and source is required: the value goes in a hidden field. --}}
                            <input type="hidden" name="source" value="{{ $lead->source }}">
                            <div class="border border-gray-200 bg-gray-100 text-gray-600 rounded-md w-full mt-1 px-3 py-2 text-sm">🔒 {{ $sourceOptions[$lead->source] ?? $lead->source }}</div>
                            @else
                            <select id="source" name="source" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                @foreach ($sourceOptions as $value => $label)
                                <option value="{{ $value }}" {{ old('source', $lead->source) === $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            @endif
                            <x-input-error :messages="$errors->get('source')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="next_follow_up_at" :value="__('db.Next Follow-up')" />
                            <x-text-input id="next_follow_up_at" name="next_follow_up_at" type="date" class="w-full mt-1" :value="old('next_follow_up_at', $lead->next_follow_up_at?->toDateString())" :max="now()->addDays(\App\Support\LeadGuard::MAX_FOLLOW_UP_DAYS)->toDateString()" />
                            @unless (in_array($lead->status, \App\Support\LeadGuard::PROGRESS_STATUSES, true))
                            <p class="text-xs mt-1 {{ (int) $lead->follow_up_count >= \App\Support\LeadGuard::MAX_FOLLOW_UPS ? 'text-red-700 font-semibold' : 'text-gray-500' }}">{{ __('db.Follow-ups used: :n of :max', ['n' => (int) $lead->follow_up_count, 'max' => \App\Support\LeadGuard::MAX_FOLLOW_UPS]) }}</p>
                            @endunless
                            <x-input-error :messages="$errors->get('next_follow_up_at')" class="mt-1" />
                        </div>
                    </div>
                    <div>
                        <x-input-label for="notes" :value="__('db.Notes')" />
                        <textarea id="notes" name="notes" rows="3" class="border-gray-300 rounded-md shadow-sm w-full mt-1">{{ old('notes', $lead->notes) }}</textarea>
                        @if ($identityLocks && filled($lead->notes))
                        <p class="text-xs text-gray-500 mt-1">🔒 {{ __('db.Add your note after the existing text; what is already written stays.') }}</p>
                        @endif
                        <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                    </div>
                    <div class="flex justify-between items-center pt-2">
                        <p class="text-xs text-gray-400">{{ __('db.Added :date by :name', ['date' => $lead->created_at->format('d M Y'), 'name' => $lead->createdBy?->name ?? '—']) }}</p>
                        <button class="text-white text-sm font-semibold px-5 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-plum);">{{ __('db.Save Changes') }}</button>
                    </div>
                </form>

                @if ($lead->nikah_profile_id)
                {{-- Locked for counselors (customer service collects the fee) — see services.nikah.nc_collects_verification_fee --}}
                @if (\App\Support\CustomerService::canCollectFee(auth()->user()) && !\App\Support\CustomerService::isCsr(auth()->user()))
                <div class="mt-6 pt-6 border-t">
                    @include('matchmaker.nikah._payment-form', ['profile' => $lead->nikahProfile])
                </div>
                @endif

                @php $pendingReceivedInterests = $lead->nikahProfile->receivedInterests()->where('status', 'pending')->with('sender.user')->latest()->get(); @endphp
                @if ($pendingReceivedInterests->isNotEmpty())
                <div class="mt-6 pt-6 border-t">
                    @include('matchmaker.nikah._interest-inbox', ['interests' => $pendingReceivedInterests])
                </div>
                @endif
                @endif

                {{-- New client credentials — one-time display (session flash,
                     gone on the next page load) right after
                     NikahProfileWizardController::finalize() creates a
                     brand-new account, so there's something real to
                     copy-paste the moment this page loads instead of a
                     random unknown password. --}}
                @if (session('new_client_credentials'))
                @php
                    $newCreds = session('new_client_credentials');
                    $credsMessage = "Assalamu Alaikum {$lead->name}! Here's your Sallaamti login:\n"
                        . "Username: {$newCreds['identifier']}\n"
                        . "Password: {$newCreds['password']}\n"
                        . "Download the app: {$newCreds['app_url']}\n"
                        . "Log in and you'll be asked to set your own password.";
                @endphp
                <div class="mt-6 pt-6 border-t">
                    <div class="rounded-xl p-4 border-2" style="border-color: var(--gold, #d4af37)">
                        <h4 class="font-semibold text-gray-700 mb-1">🔑 {{ __('db.New Client Credentials — Send This Now') }}</h4>
                        <p class="text-xs text-gray-500 mb-3">{{ __("db.Shown once — copy and send it to :name now. If you miss it, set a new password from \"Client Login Password\" below.", ['name' => $lead->name]) }}</p>
                        <div class="flex flex-wrap items-center gap-2 text-sm mb-3">
                            <span class="px-2 py-1 bg-gray-50 rounded-lg border">{{ $newCreds['is_email'] ? __('db.Email') : __('db.Phone') }}: <strong>{{ $newCreds['identifier'] }}</strong></span>
                            <span class="px-2 py-1 bg-gray-50 rounded-lg border">{{ __('db.Password') }}: <strong>{{ $newCreds['password'] }}</strong></span>
                        </div>
                        <button type="button"
                            onclick="navigator.clipboard.writeText({{ Js::from($credsMessage) }}); this.textContent = {{ Js::from('✅ ' . __('db.Copied!')) }}; setTimeout(() => this.textContent = {{ Js::from('📋 ' . __('db.Copy Credentials')) }}, 1500);"
                            class="text-xs font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: var(--gold, #d4af37)">📋 {{ __('db.Copy Credentials') }}</button>
                        <a href="{{ $newCreds['app_url'] }}" target="_blank" rel="noopener" class="text-xs font-semibold px-3 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50 ml-2">📲 {{ __('db.Open Play Store Link') }}</a>
                    </div>
                </div>
                @endif

                {{-- Status — the client now sees/responds to proposals and consent
                     requests inside the Sallaamti app itself (see "New Client
                     Credentials" above and "Client Login Password" below) rather
                     than through a separate progress-page link. --}}
                <div class="mt-6 pt-6 border-t">
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full {{ $lead->isMatched() ? 'bg-green-100 text-green-800' : 'bg-amber-50 text-amber-700' }}">
                        {{ __('db.Current status:') }} {{ $lead->progressStageLabel() }}
                    </span>
                </div>

                {{-- Login password — a walk-in-registered client's account otherwise only ever gets a random, never-shown password, so this is the only way they get real (cross-device, not just this-device-trusted) login credentials --}}
                @if ($lead->nikahProfile?->user)
                <div class="mt-6 pt-6 border-t">
                    <h4 class="font-semibold text-gray-700 mb-1">🔑 {{ __('db.Client Login Password') }}</h4>
                    <p class="text-xs text-gray-500 mb-3">{{ __("db.Set a temporary password so :name can log into the Sallaamti app/website themselves. They'll be prompted to choose their own on first login.", ['name' => $lead->name]) }}</p>
                    <form method="POST" action="{{ route('matchmaker.clients.set-password', $lead) }}" class="flex flex-wrap items-center gap-2"
                        onsubmit="document.getElementById('set-password-confirm-{{ $lead->id }}').value = document.getElementById('set-password-input-{{ $lead->id }}').value; return confirm({{ Js::from(__("db.Set this as the client's new login password?")) }})">
                        @csrf
                        <input type="text" name="password" id="set-password-input-{{ $lead->id }}" required minlength="8"
                            placeholder="{{ __('db.Temporary password') }}" class="border-gray-300 rounded-lg text-sm">
                        <input type="hidden" name="password_confirmation" id="set-password-confirm-{{ $lead->id }}">
                        <button type="button"
                            onclick="const chars='ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; let v=''; for(let i=0;i<10;i++){v+=chars[Math.floor(Math.random()*chars.length)];} document.getElementById('set-password-input-{{ $lead->id }}').value=v;"
                            class="text-xs font-semibold px-2 py-1.5 rounded-lg border" style="border-color: var(--mm-plum); color: var(--mm-plum);">🎲 {{ __('db.Generate') }}</button>
                        <button type="button"
                            onclick="navigator.clipboard.writeText(document.getElementById('set-password-input-{{ $lead->id }}').value); this.textContent = {{ Js::from('✅ ' . __('db.Copied!')) }}; setTimeout(() => this.textContent = {{ Js::from('📋 ' . __('db.Copy')) }}, 1500);"
                            class="text-xs font-semibold px-2 py-1.5 rounded-lg border" style="border-color: var(--mm-plum); color: var(--mm-plum);">📋 {{ __('db.Copy') }}</button>
                        <button type="submit" class="text-xs font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: var(--mm-plum);">{{ __('db.Set Password') }}</button>
                    </form>
                </div>
                @endif
            </div>

            {{-- === REQUIREMENTS === --}}
            <div x-show="tab === 'requirements'" class="p-6"
                x-data="{
                    items: {{ Js::from($lead->requirement?->items->map(fn($i) => ['requirement_type' => $i->requirement_type, 'requirement_value' => $i->requirement_value, 'priority' => $i->priority, 'notes' => $i->notes])->values() ?? []) }},
                    addRow() { this.items.push({ requirement_type: 'city', requirement_value: '', priority: 'preferred', notes: '' }) },
                    removeRow(i) { this.items.splice(i, 1) },
                }">
                <p class="text-sm text-gray-500 mb-4">{{ __('db.What this client is looking for in a match — used to guide candidate search. Saving replaces the full list below.') }}</p>

                <form method="POST" action="{{ route('matchmaker.clients.requirements.save', $lead) }}" class="space-y-4">
                    @csrf
                    <div class="space-y-2">
                        <template x-for="(item, i) in items" :key="i">
                            <div class="flex flex-wrap items-start gap-2 bg-gray-50 rounded-lg p-3">
                                <select :name="'items[' + i + '][requirement_type]'" x-model="item.requirement_type" class="border-gray-300 rounded text-sm">
                                    @foreach (\App\Models\MatchmakingRequirementItem::TYPES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <input type="text" :name="'items[' + i + '][requirement_value]'" x-model="item.requirement_value" placeholder="{{ __('db.Value (e.g. Lahore, 25-32 yrs)') }}" class="border-gray-300 rounded text-sm flex-1 min-w-[10rem]" required>
                                <select :name="'items[' + i + '][priority]'" x-model="item.priority" class="border-gray-300 rounded text-sm">
                                    <option value="must_have">{{ __('db.Must Have') }}</option>
                                    <option value="preferred">{{ __('db.Preferred') }}</option>
                                    <option value="flexible">{{ __('db.Flexible') }}</option>
                                </select>
                                <input type="text" :name="'items[' + i + '][notes]'" x-model="item.notes" placeholder="{{ __('db.Notes (optional)') }}" class="border-gray-300 rounded text-sm flex-1 min-w-[8rem]">
                                <button type="button" @click="removeRow(i)" class="text-red-500 text-xs px-2 py-1.5">{{ __('db.Remove') }}</button>
                            </div>
                        </template>
                    </div>

                    <button type="button" @click="addRow()" class="text-sm font-semibold px-3 py-1.5 rounded-lg border" style="border-color: var(--mm-plum); color: var(--mm-plum);">+ {{ __('db.Add Requirement') }}</button>

                    <div>
                        <x-input-label for="req_notes" :value="__('db.General Notes')" />
                        <textarea id="req_notes" name="notes" rows="2" class="border-gray-300 rounded-md shadow-sm w-full mt-1">{{ $lead->requirement?->notes }}</textarea>
                    </div>

                    <div class="flex justify-end pt-2">
                        <button class="text-white text-sm font-semibold px-5 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-plum);">{{ __('db.Save Requirements') }}</button>
                    </div>
                </form>
            </div>

            {{-- === SHORTLIST === --}}
            <div x-show="tab === 'shortlist'" class="p-6">
                @if ($verificationState !== 'verified' && !$canManageTeam)
                <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-3 mb-4">🔒 {{ __('db.This client is not verified yet. Customer service verifies them first; then you can build the shortlist and send proposals.') }}</p>
                @endif

                {{-- Suggested matches — ranked against the saved Requirements, see App\Services\Matchmaking\CompatibilityScorer --}}
                <div class="mb-6">
                    <h4 class="text-sm font-semibold text-gray-700 mb-2">🎯 {{ __('db.Suggested Matches') }}</h4>
                    @if (!$canManageTeam)
                    <p class="text-xs text-gray-500 mb-2">{{ __("db.Only profiles that match this client's requirements are shown. Add candidates from here.") }}</p>
                    @endif
                    @if (!$canManageTeam && $poolBlock && $poolBlock !== 'no_requirements')
                    @if ($poolBlock === 'no_gender')
                    <p class="text-sm text-amber-700">{{ \App\Support\ClientCandidatePool::blockMessage($poolBlock) }}</p>
                    @endif
                    @elseif (!$lead->requirement || $lead->requirement->items->isEmpty())
                    <p class="text-sm text-gray-400">{{ __('db.Save') }} <a href="#" @click.prevent="tab = 'requirements'" class="hover:underline" style="color: var(--mm-plum);">{{ __('db.Requirements') }}</a> {{ __("db.first — suggestions are ranked against what's saved there.") }}</p>
                    @elseif ($suggestions->isEmpty())
                    @if ($canManageTeam)
                    <p class="text-sm text-gray-400">{{ __('db.No strong matches against the saved requirements right now — try widening them, or search manually below.') }}</p>
                    @else
                    <p class="text-sm text-gray-400">{{ __("db.No profiles match this client's requirements yet. Check back later, or review the requirements with the client.") }}</p>
                    @endif
                    @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($suggestions as $row)
                        @php $profile = $row['profile']; $result = $row['result']; @endphp
                        <div class="border border-gray-100 rounded-lg p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-medium text-gray-800">{{ $profile->user?->name ?? __('db.Deleted account') }}</p>
                                <span class="text-xs font-semibold px-2 py-0.5 rounded-full shrink-0 whitespace-nowrap
                                    {{ $result['score'] >= 70 ? 'bg-green-100 text-green-800' : ($result['score'] >= 40 ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-600') }}">
                                    {{ $result['score'] >= 70 ? '🟢 ' . __('db.High') : ($result['score'] >= 40 ? '🟡 ' . __('db.Medium') : '⚪ ' . __('db.Low')) }} · {{ $result['score'] }}%
                                </span>
                            </div>
                            <p class="text-xs text-gray-500">{{ $profile->user?->gender ? ucfirst($profile->user->gender) . ', ' : '' }}{{ $profile->age }} yrs, {{ $profile->city }} @if($profile->sect) · {{ $profile->sect }} @endif</p>
                            @if ($result['matched']->isNotEmpty())
                            <p class="text-xs text-green-700 mt-1">✓ {{ __('db.Matches: :list', ['list' => $result['matched']->pluck('requirement_type')->map(fn($t) => \App\Models\MatchmakingRequirementItem::TYPES[$t] ?? $t)->implode(', ')]) }}</p>
                            @endif
                            <form method="POST" action="{{ route('matchmaker.clients.shortlist.add', $lead) }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="nikah_profile_id" value="{{ $profile->id }}">
                                <button class="text-xs text-white px-2 py-1 rounded" style="background: var(--mm-plum);">+ {{ __('db.Add to Shortlist') }}</button>
                            </form>
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                @if ($lead->shortlistItems->isEmpty())
                <p class="text-sm text-gray-400 mb-4">{{ $canManageTeam ? __('db.Nothing shortlisted yet — search below to add candidates.') : __('db.Nothing shortlisted yet — add candidates from the suggested matches above.') }}</p>
                @else
                <div class="space-y-2 mb-6">
                    @foreach ($lead->shortlistItems as $item)
                    <div class="flex items-center justify-between bg-gray-50 rounded-lg p-3">
                        <div>
                            <p class="font-medium text-gray-800">
                                <a href="{{ route('matchmaker.nikah.show', $item->nikah_profile_id) }}" class="hover:underline">{{ $item->nikahProfile->user?->name ?? __('db.Deleted account') }}</a>
                                <span class="text-xs text-gray-400 ml-1">{{ __('db.:age yrs, :city', ['age' => $item->nikahProfile->age, 'city' => $item->nikahProfile->city]) }}</span>
                            </p>
                            @if ($item->note)
                            <p class="text-xs text-gray-500 mt-0.5">{{ $item->note }}</p>
                            @endif
                            <p class="text-xs text-gray-400 mt-0.5">
                                {{ __('db.Shared :time', ['time' => $item->created_at->diffForHumans()]) }}
                                @if ($item->sent_at)
                                · {{ __('db.Marked sent :time', ['time' => $item->sent_at->diffForHumans()]) }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-1">
                        {{-- Same one-tap step as the NC app (audit M1) --}}
                        @if ($lead->nikah_profile_id && ($verificationState === 'verified' || $canManageTeam))
                        <form method="POST" action="{{ route('matchmaker.clients.shortlist.finalize', [$lead, $item]) }}">
                            @csrf
                            <button class="text-xs font-semibold text-white px-3 py-1.5 rounded-lg hover:opacity-90" style="background: var(--mm-plum);">✅ {{ __('db.Finalize → Proposal') }}</button>
                        </form>
                        @endif
                        <form method="POST" action="{{ route('matchmaker.clients.shortlist.remove', [$lead, $item]) }}" onsubmit="return confirm({{ Js::from(__('db.Remove from shortlist?')) }})">
                            @csrf
                            @method('DELETE')
                            <button class="text-xs text-red-500 px-2 py-1">{{ __('db.Remove') }}</button>
                        </form>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif

                {{-- Free search: team managers only (owner, 24 Dec 2026). --}}
                @if ($canManageTeam)
                <details class="mt-2" {{ request()->hasAny(['search_city', 'search_gender', 'search_sect']) ? 'open' : '' }}>
                    <summary class="text-sm font-medium cursor-pointer" style="color: var(--mm-plum);">+ {{ __('db.Search verified profiles to add') }}</summary>
                    <form method="GET" action="{{ route('matchmaker.clients.show', $lead) }}#shortlist" class="flex flex-wrap gap-3 items-end mt-3 mb-3">
                        <div>
                            <label class="text-xs text-gray-500">{{ __('db.Gender') }}</label>
                            <select name="search_gender" class="border-gray-300 rounded text-sm block">
                                <option value="">{{ __('db.Any') }}</option>
                                <option value="male" {{ request('search_gender') === 'male' ? 'selected' : '' }}>{{ __('db.Male') }}</option>
                                <option value="female" {{ request('search_gender') === 'female' ? 'selected' : '' }}>{{ __('db.Female') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs text-gray-500">{{ __('db.City') }}</label>
                            <input type="text" name="search_city" value="{{ request('search_city') }}" class="border-gray-300 rounded text-sm block w-40">
                        </div>
                        <div>
                            <label class="text-xs text-gray-500">{{ __('db.Sect') }}</label>
                            <input type="text" name="search_sect" value="{{ request('search_sect') }}" class="border-gray-300 rounded text-sm block w-40">
                        </div>
                        <button class="text-white text-sm px-4 py-2 rounded" style="background: var(--mm-plum-dark);">{{ __('db.Search') }}</button>
                    </form>

                    @if ($searchResults->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($searchResults as $profile)
                        <div class="flex items-center justify-between border border-gray-100 rounded-lg p-3">
                            <div>
                                <p class="text-sm font-medium text-gray-800">{{ $profile->user?->name ?? __('db.Deleted account') }}</p>
                                <p class="text-xs text-gray-500">{{ __('db.:age yrs, :city', ['age' => $profile->age, 'city' => $profile->city]) }} @if($profile->sect) · {{ $profile->sect }} @endif</p>
                            </div>
                            <form method="POST" action="{{ route('matchmaker.clients.shortlist.add', $lead) }}">
                                @csrf
                                <input type="hidden" name="nikah_profile_id" value="{{ $profile->id }}">
                                <button class="text-xs text-white px-2 py-1 rounded" style="background: var(--mm-plum);">+ {{ __('db.Add') }}</button>
                            </form>
                        </div>
                        @endforeach
                    </div>
                    @elseif (request()->hasAny(['search_city', 'search_gender', 'search_sect']))
                    <p class="text-sm text-gray-400">{{ __('db.No matching profiles found.') }}</p>
                    @endif
                </details>
                @endif
            </div>

            {{-- Consent tab removed (owner, 28 Nov 2026, same as the NC app): consent is recorded automatically when a proposal batch is started. --}}

            {{-- === PROPOSALS (proposal batches) === --}}
            <div x-show="tab === 'batches'" class="p-6 space-y-6">
                @if ($lead->nikah_package_id)
                <div class="text-xs px-3 py-2 rounded-lg {{ $lead->packageExpired() ? 'bg-red-50 text-red-700' : 'bg-gray-50 text-gray-600' }}">
                    📦 {{ $lead->nikahPackage->name }}
                    @if ($lead->package_started_at)
                    — {{ __('db.started :date', ['date' => $lead->package_started_at->format('d M Y')]) }}
                    @endif
                    @if ($lead->packageExpired())
                    — <strong>{{ __('db.expired') }}</strong> {{ $lead->package_expires_at->format('d M Y') }}
                    @elseif ($lead->package_expires_at)
                    — {{ __('db.active until :date', ['date' => $lead->package_expires_at->format('d M Y')]) }}
                    @endif
                    @if ($lead->nikahPackage->proposal_limit)
                    · {{ __('db.:remaining of :limit proposals remaining', ['remaining' => $lead->remainingProposalAllowance(), 'limit' => $lead->nikahPackage->proposal_limit]) }}
                    @endif
                </div>
                @else
                <p class="text-sm text-gray-500 bg-gray-50 rounded-lg p-3">{{ __("db.No package active yet. The client can choose and pay on their progress link, or you can send their payment here (same as the NC app).") }}</p>
                @if ($lead->package_payment_status === 'submitted')
                    <p class="text-sm bg-yellow-50 text-yellow-800 rounded-lg p-3 mt-2">⏳ {{ __('db.Package payment sent: waiting for admin.') }}</p>
                @else
                    @php $mmPackages = \App\Models\NikahPackage::active()->get()->reject(fn ($pk) => $pk->isOneTime()); @endphp
                    @if ($mmPackages->isNotEmpty())
                    <details class="mt-2">
                        <summary class="cursor-pointer text-sm font-semibold" style="color: var(--mm-plum);">💳 {{ __('db.Send package payment for this client') }}</summary>
                        <form method="POST" action="{{ route('matchmaker.clients.package-payment', $lead) }}" enctype="multipart/form-data" class="grid sm:grid-cols-2 gap-3 mt-3">
                            @csrf
                            <select name="nikah_package_id" required class="border-gray-300 rounded-lg text-sm">
                                @foreach ($mmPackages as $pk)<option value="{{ $pk->id }}">{{ $pk->name }} · Rs {{ number_format($pk->price) }}</option>@endforeach
                            </select>
                            <select name="payment_method" required class="border-gray-300 rounded-lg text-sm">
                                <option value="jazzcash">JazzCash</option><option value="easypaisa">Easypaisa</option><option value="bank_transfer">{{ __('db.Bank transfer') }}</option>
                            </select>
                            <input name="payment_reference" maxlength="100" placeholder="{{ __('db.Transaction ID') }}" class="border-gray-300 rounded-lg text-sm">
                            <input type="file" name="payment_screenshot" accept="image/*" required class="text-sm">
                            <button class="sm:col-span-2 text-white text-sm font-semibold px-4 py-2 rounded-lg hover:opacity-90" style="background: var(--mm-plum);">{{ __('db.Send for admin check') }}</button>
                        </form>
                    </details>
                    @endif
                @endif
                @endif

                @unless ($lead->nikah_profile_id)
                <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-3">{{ __("db.Link or register this client's Nikah profile before you can send them a proposal batch.") }}</p>
                @elseif ($verificationState !== 'verified' && !$canManageTeam)
                {{-- Consent is recorded automatically when a batch starts
                     (owner, 28 Nov 2026); the real gate is verification. --}}
                <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-3">{{ __('db.This client is not verified yet. Customer service verifies them first; then you can build the shortlist and send proposals.') }}</p>
                @else
                <form method="POST" action="{{ route('matchmaker.clients.batches.create', $lead) }}">
                    @csrf
                    <button class="text-sm font-semibold px-4 py-2.5 rounded-lg text-white hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-plum);">➕ {{ __('db.Start New Proposal Batch') }}</button>
                </form>
                @endunless

                @forelse ($lead->proposalBatches as $batch)
                <div class="border border-gray-100 rounded-xl overflow-hidden">
                    <div class="flex flex-wrap justify-between items-center gap-2 px-4 py-3 bg-gray-50">
                        <div>
                            <span class="font-semibold text-gray-800">{{ __('db.Batch #:number', ['number' => $batch->batch_number]) }}</span>
                            <span class="text-xs px-2 py-0.5 rounded-full ml-2
                                {{ match($batch->status) {
                                    'draft' => 'bg-gray-100 text-gray-600',
                                    'ready' => 'bg-blue-100 text-blue-800',
                                    'sent' => 'bg-amber-100 text-amber-800',
                                    'partially_responded' => 'bg-purple-100 text-purple-800',
                                    'completed' => 'bg-green-100 text-green-800',
                                    'expired' => 'bg-gray-100 text-gray-500',
                                    'cancelled' => 'bg-red-100 text-red-700',
                                    default => 'bg-gray-100 text-gray-600',
                                } }}">
                                {{ ucfirst(str_replace('_', ' ', $batch->status)) }}
                            </span>
                        </div>
                        @if (in_array($batch->status, ['draft', 'ready'], true) && $batch->proposals->isNotEmpty())
                        <form method="POST" action="{{ route('matchmaker.clients.batches.send', [$lead, $batch]) }}" onsubmit="return confirm({{ Js::from(__('db.Mark this batch as sent? :name will see these candidates on their own progress link and can respond there.', ['name' => $lead->name])) }})">
                            @csrf
                            <button class="text-xs font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: var(--mm-plum-dark);">{{ __('db.Mark as Sent') }} →</button>
                        </form>
                        @endif
                    </div>

                    <div class="p-4 space-y-3">
                        @forelse ($batch->proposals as $proposal)
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b last:border-0 pb-3 last:pb-0">
                            <div class="flex-1 min-w-[12rem]">
                                <p class="font-medium text-gray-800 text-sm">{{ $proposal->candidate->user?->name ?? __('db.Deleted account') }}</p>
                                <p class="text-xs text-gray-400">{{ __('db.:age yrs, :city', ['age' => $proposal->candidate->age, 'city' => $proposal->candidate->city]) }}</p>
                                @if ($proposal->match_reasons)
                                <p class="text-xs text-gray-500 mt-1">{{ implode(' · ', $proposal->match_reasons) }}</p>
                                @endif
                                <span class="inline-block mt-1 text-xs px-2 py-0.5 rounded-full
                                    {{ match($proposal->response) {
                                        'interested' => 'bg-green-100 text-green-800',
                                        'not_interested' => 'bg-red-100 text-red-700',
                                        'maybe' => 'bg-amber-100 text-amber-800',
                                        'need_more_information' => 'bg-blue-100 text-blue-800',
                                        default => 'bg-gray-100 text-gray-600',
                                    } }}">
                                    {{ $proposal->response ? ucfirst(str_replace('_', ' ', $proposal->response)) : ucfirst($proposal->status) }}
                                </span>
                                @if ($proposal->nikahInterest)
                                <span class="inline-block mt-1 ml-1 text-xs px-2 py-0.5 rounded-full
                                    {{ match($proposal->nikahInterest->status) {
                                        'accepted' => 'bg-pink-100 text-pink-800',
                                        'declined' => 'bg-red-100 text-red-700',
                                        default => 'bg-blue-100 text-blue-800',
                                    } }}">
                                    {{ match($proposal->nikahInterest->status) {
                                        'accepted' => '💞 ' . __('db.Mutual Interest!'),
                                        'declined' => __('db.Candidate Declined'),
                                        default => __('db.Awaiting Candidate'),
                                    } }}
                                </span>
                                @endif
                            </div>

                            @if ($batch->status === 'draft')
                            <form method="POST" action="{{ route('matchmaker.clients.batches.proposals.remove', [$lead, $batch, $proposal]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="text-xs text-red-500 px-2 py-1">{{ __('db.Remove') }}</button>
                            </form>
                            @elseif ($proposal->sent_at && !$proposal->response)
                            <span class="text-xs text-gray-400">{{ __('db.Waiting for :name to respond on their progress link', ['name' => $lead->name]) }}</span>
                            @endif
                        </div>
                        @empty
                        <p class="text-sm text-gray-400">{{ __('db.No candidates added yet.') }}</p>
                        @endforelse

                        @if ($batch->status === 'draft')
                        <form method="POST" action="{{ route('matchmaker.clients.batches.proposals.add', [$lead, $batch]) }}" class="flex flex-wrap gap-2 items-end pt-2">
                            @csrf
                            <div class="flex-1 min-w-[12rem]">
                                <label class="text-xs text-gray-500">{{ __('db.Add from shortlist') }}</label>
                                <select name="candidate_profile_id" required class="border-gray-300 rounded text-sm w-full">
                                    <option value="">{{ __('db.Choose a candidate…') }}</option>
                                    @foreach ($lead->shortlistItems as $item)
                                    @unless ($batch->proposals->pluck('candidate_profile_id')->contains($item->nikah_profile_id))
                                    <option value="{{ $item->nikah_profile_id }}">{{ $item->nikahProfile->user?->name ?? __('db.Deleted account') }} — {{ __('db.:age yrs, :city', ['age' => $item->nikahProfile->age, 'city' => $item->nikahProfile->city]) }}</option>
                                    @endunless
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex-1 min-w-[12rem]">
                                <label class="text-xs text-gray-500">{{ __('db.Why this match (optional)') }}</label>
                                <input type="text" name="match_reasons[]" class="border-gray-300 rounded text-sm w-full" placeholder="{{ __('db.Same city, similar age…') }}">
                            </div>
                            <button class="text-xs font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: var(--mm-plum);">+ {{ __('db.Add Candidate') }}</button>
                        </form>
                        @if ($lead->shortlistItems->isEmpty())
                        <p class="text-xs text-gray-400">{{ __('db.Shortlist a profile first (see the Shortlist tab) — batches are built from shortlisted candidates.') }}</p>
                        @endif
                        @endif
                    </div>
                </div>
                @empty
                <p class="text-sm text-gray-400">{{ __('db.No proposal batches yet.') }}</p>
                @endforelse
            </div>

            {{-- === TIMELINE === --}}
            <div x-show="tab === 'timeline'" class="p-6">
                @forelse ($lead->timelineEvents as $event)
                <div class="flex gap-3 py-3 border-b last:border-0">
                    <span class="text-lg leading-none">{{ match(true) {
                        str_contains($event->event_type, 'proposal') => '💌',
                        str_contains($event->event_type, 'shortlist') || str_contains($event->event_type, 'shared') => '⭐',
                        str_contains($event->event_type, 'requirement') => '📋',
                        str_contains($event->event_type, 'consent') => '✅',
                        str_contains($event->event_type, 'package') => '💳',
                        str_contains($event->event_type, 'registration') || str_contains($event->event_type, 'profile') => '📝',
                        str_contains($event->event_type, 'status') || str_contains($event->event_type, 'reassigned') => '🔄',
                        default => '🕓',
                    } }}</span>
                    <div>
                        <p class="text-sm text-gray-800">{{ $event->description }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $event->created_at->format('d M Y, g:i A') }} @if($event->matchmaker) · {{ $event->matchmaker->name }} @endif</p>
                    </div>
                </div>
                @empty
                <p class="text-sm text-gray-400">{{ __('db.No activity logged yet.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</x-matchmaker-layout>
