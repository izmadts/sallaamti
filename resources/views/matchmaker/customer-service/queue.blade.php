<x-matchmaker-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">🛡️ {{ __('db.Verify queue') }}</h2>
    </x-slot>

    {{-- Owner, 29 Dec 2026: customer service (CR) checks the fee receipt and
         the profile, then marks "Checked ✓" or "Problem" with a note. The
         admin gives the final Confirm + Verify. --}}
    @php $checksOnly = \App\Support\ProfileVerification::checksOnly(auth()->user()); @endphp
    <div class="py-6 max-w-5xl mx-auto px-3 sm:px-6 space-y-4">

        <div class="rounded-xl p-4 bg-teal-50 border border-teal-200 text-sm text-teal-900 space-y-1">
            <p class="font-bold">{{ __('db.How it works') }}</p>
            <p>1️⃣ {{ __('db.Open the receipt: is the amount right, is the transaction ID real, is it not used on another profile?') }}</p>
            <p>2️⃣ {{ __('db.Open the profile: name, age, city and photo look real?') }}</p>
            <p>3️⃣ {{ __('db.All good: press "Checked". Something wrong: press "Problem" and write what.') }}</p>
            <p>4️⃣ {{ __('db.The admin then confirms the payment and verifies the profile.') }}</p>
        </div>

        @forelse ($profiles as $profile)
            @php
                $lead = $leads[$profile->id] ?? null;
                $confirmed = $profile->payment_status === 'confirmed';
                $dupes = $profile->duplicatePaymentProfiles();
            @endphp
            <div x-data="{ problem: false }" class="bg-white rounded-xl shadow-sm p-4 border-l-4 {{ $profile->csr_check === 'ok' ? 'border-green-500' : ($profile->csr_check === 'problem' ? 'border-red-500' : 'border-yellow-400') }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 space-y-1">
                        <p class="font-semibold text-gray-800">#{{ $profile->id }} · {{ $profile->user?->name ?? '—' }}
                            <span class="text-xs font-normal text-gray-500">{{ $profile->age ? $profile->age . ' ' . __('db.yrs') : '' }} · {{ $profile->city }} · {{ ucfirst((string) $profile->user?->gender) }}</span>
                        </p>
                        <p class="text-sm text-gray-700">💵 Rs. {{ number_format((float) $profile->payment_amount) }} · {{ ucfirst(str_replace('_', ' ', (string) $profile->payment_method)) }}@if ($profile->payment_reference) · {{ __('db.Ref') }}: <strong>{{ $profile->payment_reference }}</strong>@endif</p>
                        <p class="text-xs flex flex-wrap gap-2">
                            <span class="px-2 py-0.5 rounded-full {{ $confirmed ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">{{ $confirmed ? __('db.Payment confirmed by admin') : __('db.Payment not confirmed yet') }}</span>
                            @if ($profile->csr_check === 'ok')<span class="px-2 py-0.5 rounded-full bg-green-600 text-white font-semibold">✓ {{ __('db.Checked') }} · {{ $profile->csrCheckedBy?->name }}</span>@endif
                            @if ($profile->csr_check === 'problem')<span class="px-2 py-0.5 rounded-full bg-red-600 text-white font-semibold">⚠️ {{ __('db.Problem') }}: {{ $profile->csr_check_note }}</span>@endif
                            @if ($lead)<span class="text-gray-500">{{ __('db.Counselor') }}: {{ $lead->assignedTo?->name ?? __('db.Unassigned') }}</span>@endif
                            @if ($profile->payment_submitted_at)<span class="text-gray-400">{{ $profile->payment_submitted_at->diffForHumans() }}</span>@endif
                        </p>
                        @if ($dupes->isNotEmpty())
                        <p class="text-sm font-semibold text-red-700 bg-red-50 rounded px-2 py-1">⚠️ {{ __('db.This receipt or transaction ID is also on profile') }} @foreach ($dupes as $d)#{{ $d->id }}@if (! $loop->last), @endif @endforeach</p>
                        @endif
                    </div>
                    @if ($profile->payment_screenshot)
                    <a href="{{ route('nikah.file', [$profile, 'payment_screenshot']) }}" target="_blank" class="block">
                        <img src="{{ route('nikah.file', [$profile, 'payment_screenshot']) }}" alt="{{ __('db.Receipt') }}" class="w-28 h-28 object-cover rounded-lg border hover:opacity-80">
                    </a>
                    @endif
                </div>

                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="{{ route('matchmaker.nikah.show', $profile) }}" class="text-sm font-semibold px-4 py-2 rounded-lg bg-teal-600 text-white hover:bg-teal-700 hover:-translate-y-0.5 transition">👤 {{ __('db.Open profile') }}</a>
                    <a href="{{ route('matchmaker.csr.profile.edit', $profile) }}" class="text-sm font-semibold px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 hover:-translate-y-0.5 transition">✏️ {{ __('db.Edit profile') }}</a>
                    @if ($checksOnly)
                    <form method="POST" action="{{ route('matchmaker.csr.approve', $profile) }}">
                        @csrf
                        <button class="text-white text-sm font-semibold px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 hover:-translate-y-0.5 transition">✓ {{ __('db.Checked, all good') }}</button>
                    </form>
                    <button type="button" @click="problem = !problem" class="text-white text-sm font-semibold px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 hover:-translate-y-0.5 transition">⚠️ {{ __('db.Problem') }}</button>
                    @else
                    @if ($confirmed)
                    <form method="POST" action="{{ route('matchmaker.csr.approve', $profile) }}">
                        @csrf
                        <button class="text-white text-sm font-semibold px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 hover:-translate-y-0.5 transition">✅ {{ __('db.Verify') }}</button>
                    </form>
                    @endif
                    <button type="button" @click="problem = !problem" class="text-white text-sm font-semibold px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 transition">✕ {{ __('db.Reject') }}</button>
                    @endif
                </div>
                <form x-show="problem" x-cloak method="POST" action="{{ route('matchmaker.csr.reject', $profile) }}" class="mt-3 flex flex-wrap gap-2">
                    @csrf
                    <input type="text" name="rejection_reason" required minlength="5" maxlength="500" class="flex-1 min-w-[220px] border-gray-300 rounded-lg text-sm" placeholder="{{ __('db.What is wrong? e.g. amount is less, receipt is old, photo is not real') }}">
                    <button class="text-white text-sm font-semibold px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700">{{ __('db.Save') }}</button>
                </form>
            </div>
        @empty
            <p class="bg-white rounded-xl shadow-sm p-6 text-center text-gray-500">✅ {{ __('db.Nothing waiting. Every client with a receipt is verified.') }}</p>
        @endforelse

        {{ $profiles->links() }}
    </div>
</x-matchmaker-layout>
