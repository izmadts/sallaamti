<x-matchmaker-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('matchmaker.clients.index') }}" class="text-gray-400 hover:text-gray-600">{{ __('db.My Clients') }}</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">{{ __('db.Add Client') }}</span>
        </div>
    </x-slot>

    <div class="max-w-2xl mx-auto">
        <div class="bg-white rounded-xl shadow-sm p-6">
            @if ($forProfile)
            {{-- Owner, 29 Dec 2026: "New Nikah Profile" = client first, then the wizard. --}}
            <h2 class="text-lg font-bold text-gray-800 mb-1">💍 {{ __('db.New Nikah Profile') }}</h2>
            <div class="mb-6 flex flex-wrap gap-2 text-xs font-semibold">
                <span class="px-3 py-1.5 rounded-full text-white" style="background: var(--mm-plum);">1. {{ __('db.Client details') }}</span>
                <span class="px-3 py-1.5 rounded-full bg-gray-100 text-gray-600">2. {{ __('db.Nikah profile wizard') }} →</span>
            </div>
            <p class="text-sm text-gray-500 -mt-3 mb-6">{{ __('db.Fill in who the client is. Next the profile wizard opens with these details filled in, and the finished profile is linked to this client.') }}</p>
            @else
            <h2 class="text-lg font-bold text-gray-800 mb-1">{{ __('db.Add a New Client') }}</h2>
            <p class="text-sm text-gray-500 mb-6">{{ __("db.They'll be assigned to you automatically.") }}</p>
            @endif

            @if ($errors->any())
            <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
                <ul class="list-disc list-inside">
                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
                @if (session('reopen_requested'))
                <a href="{{ route('matchmaker.reopen-requests') }}" class="inline-block mt-3 text-white text-sm font-semibold px-4 py-2 rounded-lg bg-amber-500 hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm">🔓 {{ __('db.My reopen requests') }} →</a>
                @endif
            </div>
            @endif

            <x-duplicate-lead />

            <form method="POST" action="{{ route('matchmaker.clients.store') }}" class="space-y-4">
                @csrf
                @if ($forProfile)<input type="hidden" name="then_profile" value="1">@endif
                <div class="grid grid-cols-2 gap-4">
                    <div class="col-span-2">
                        <x-input-label for="name" :value="__('db.Name')" />
                        <x-text-input id="name" name="name" type="text" class="w-full mt-1" :value="old('name')" required autofocus />
                    </div>
                    <div>
                        <x-input-label for="phone" :value="__('db.Phone / WhatsApp')" />
                        <x-text-input id="phone" name="phone" type="text" class="w-full mt-1" :value="old('phone')" />
                    </div>
                    <div>
                        <x-input-label for="email" :value="__('db.Email')" />
                        <x-text-input id="email" name="email" type="email" class="w-full mt-1" :value="old('email')" />
                    </div>
                    <div class="col-span-2">
                        <x-lead-city-field :value="old('city')" :label="__('db.City')" />
                    </div>
                    <div>
                        <x-input-label for="gender" :value="__('db.Gender')" />
                        <select id="gender" name="gender" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                            <option value="">{{ __('db.Unknown') }}</option>
                            <option value="male" {{ old('gender') === 'male' ? 'selected' : '' }}>{{ __('db.Male') }}</option>
                            <option value="female" {{ old('gender') === 'female' ? 'selected' : '' }}>{{ __('db.Female') }}</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label for="looking_for" :value="__('db.Looking For')" />
                        <select id="looking_for" name="looking_for" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                            <option value="">{{ __('db.Unknown') }}</option>
                            <option value="self" {{ old('looking_for') === 'self' ? 'selected' : '' }}>{{ __('db.Self') }}</option>
                            <option value="family_member" {{ old('looking_for') === 'family_member' ? 'selected' : '' }}>{{ __('db.Family Member') }}</option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <x-input-label for="source" :value="__('db.Source')" />
                        <select id="source" name="source" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                            @foreach (['facebook' => __('db.Facebook'), 'instagram' => __('db.Instagram'), 'whatsapp' => __('db.WhatsApp'), 'website' => __('db.Website'), 'phone' => __('db.Phone'), 'referral' => __('db.Referral'), 'manual' => __('db.Manual'), 'other' => __('db.Other')] as $value => $label)
                            <option value="{{ $value }}" {{ old('source') === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($canManageTeam)
                    <div class="col-span-2">
                        <x-input-label for="assigned_to" :value="__('db.Assign To')" />
                        <select id="assigned_to" name="assigned_to" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                            <option value="">{{ __('db.Me (:name)', ['name' => auth()->user()->name]) }}</option>
                            @foreach ($matchmakers as $mm)
                            <option value="{{ $mm->id }}" {{ old('assigned_to') == $mm->id ? 'selected' : '' }}>{{ $mm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div class="col-span-2">
                        <x-input-label for="next_follow_up_at" :value="__('db.Next Follow-up (optional)')" />
                        <x-text-input id="next_follow_up_at" name="next_follow_up_at" type="date" class="w-full mt-1" :value="old('next_follow_up_at')" />
                    </div>
                    <div class="col-span-2">
                        <x-input-label for="notes" :value="__('db.Notes')" />
                        <textarea id="notes" name="notes" rows="3" class="border-gray-300 rounded-md shadow-sm w-full mt-1">{{ old('notes') }}</textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <a href="{{ route('matchmaker.clients.index') }}" class="text-sm text-gray-500 px-4 py-2.5 hover:underline">{{ __('db.Cancel') }}</a>
                    <button class="text-white text-sm font-semibold px-5 py-2.5 rounded-lg hover:opacity-90 hover:-translate-y-0.5 transition shadow-sm" style="background: var(--mm-plum);">{{ $forProfile ? __('db.Next: profile wizard') . ' →' : __('db.Add Client') }}</button>
                </div>
            </form>
        </div>
    </div>
</x-matchmaker-layout>
