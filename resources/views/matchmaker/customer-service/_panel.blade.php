{{-- Customer service (CSR) panel: verify a client from the matchmaker dashboard
     (owner, 25 Dec 2026, audit CS1/CS2 option b). Expects $profile.
     Steps: 1. fee receipt (CSR uploads) -> 2. admin confirms payment -> 3. CSR verifies. --}}
@php
    $pay = $profile->payment_status;
    $ver = $profile->verification_status;
    $fee = $profile->applicableVerificationFee();
    $step = $ver === 'verified' ? 4 : ($pay === 'confirmed' || $fee <= 0 ? 3 : ($pay === 'submitted' ? 2 : 1));
@endphp
<div class="bg-white rounded-xl shadow-sm border-2 p-5 space-y-4" style="border-color: #0d9488;">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-bold text-gray-800">🛡️ {{ __('db.Customer Service: verify this client') }}</h3>
        <a href="{{ route('matchmaker.csr.queue') }}" class="text-sm font-semibold text-teal-700 hover:underline">{{ __('db.Verify queue') }} →</a>
    </div>

    <ol class="grid grid-cols-3 gap-2 text-center text-xs font-semibold">
        @foreach ([1 => __('db.Fee receipt'), 2 => __('db.Admin confirms payment'), 3 => __('db.You verify')] as $n => $label)
            <li class="rounded-lg px-2 py-2 {{ $step > $n ? 'bg-green-100 text-green-800' : ($step === $n ? 'bg-teal-600 text-white' : 'bg-gray-100 text-gray-500') }}">
                {{ $step > $n ? '✅' : $n . '.' }} {{ $label }}
            </li>
        @endforeach
    </ol>

    @if ($ver === 'verified')
        <p class="text-sm bg-green-50 text-green-800 rounded-lg p-3">✅ {{ __('db.Verified. The counselor can now build the shortlist and send proposals.') }}</p>
    @elseif ($ver === 'rejected')
        <p class="text-sm bg-red-50 text-red-700 rounded-lg p-3">⛔ {{ __('db.Rejected: :reason', ['reason' => $profile->rejection_reason]) }}</p>
    @endif

    @if ($step === 1 || $step === 2)
        @include('matchmaker.nikah._payment-form', ['profile' => $profile])
    @endif

    @if ($step === 3 && $ver !== 'rejected')
        <dl class="grid grid-cols-2 gap-2 text-sm bg-gray-50 rounded-lg p-3">
            <div><dt class="text-gray-400 text-xs">{{ __('db.CNIC') }}</dt><dd class="font-semibold">{{ $profile->cnic_number ?: '—' }}</dd></div>
            <div><dt class="text-gray-400 text-xs">{{ __('db.Guardian') }}</dt><dd class="font-semibold">{{ $profile->guardian_name ?: '—' }} {{ $profile->guardian_relation ? '(' . $profile->guardian_relation . ')' : '' }}</dd></div>
            <div><dt class="text-gray-400 text-xs">{{ __('db.Guardian phone') }}</dt><dd class="font-semibold">{{ $profile->guardian_contact ?: '—' }}</dd></div>
            <div><dt class="text-gray-400 text-xs">{{ __('db.Fee') }}</dt><dd class="font-semibold">{{ $profile->payment_amount ? 'Rs. ' . number_format($profile->payment_amount) : '—' }} {{ $profile->payment_reference ? '· ' . $profile->payment_reference : '' }}</dd></div>
        </dl>
        <p class="text-sm text-gray-600">{{ __('db.Check the CNIC number, photo and details, and call the client or guardian. Then verify or reject.') }}</p>
        <div class="flex flex-wrap gap-3 items-start" x-data="{ reject: false }">
            <form method="POST" action="{{ route('matchmaker.csr.approve', $profile) }}">
                @csrf
                <button class="text-white text-sm font-semibold px-5 py-2.5 rounded-lg shadow-sm hover:-translate-y-0.5 transition bg-green-600 hover:bg-green-700">✅ {{ __('db.Verify profile') }}</button>
            </form>
            <button type="button" @click="reject = !reject" class="text-sm font-semibold px-5 py-2.5 rounded-lg border-2 border-red-500 text-red-600 hover:bg-red-50">⛔ {{ __('db.Reject') }}</button>
            <form x-show="reject" x-cloak method="POST" action="{{ route('matchmaker.csr.reject', $profile) }}" class="w-full flex flex-wrap gap-2">
                @csrf
                <input name="rejection_reason" required minlength="5" maxlength="500" placeholder="{{ __('db.Reason (the member will see it)') }}" class="flex-1 min-w-[220px] border-gray-300 rounded-lg text-sm">
                <button class="text-white text-sm font-semibold px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700">{{ __('db.Send rejection') }}</button>
            </form>
        </div>
        @error('rejection_reason') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('matchmaker.csr.profile.edit', $profile) }}" class="inline-block text-sm font-semibold px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 hover:-translate-y-0.5 transition shadow-sm">✏️ {{ __('db.Edit profile') }}</a>
        <a href="{{ route('matchmaker.nikah.show', $profile) }}" class="inline-block text-sm text-teal-700 font-semibold hover:underline">👤 {{ __('db.Open full profile') }}</a>
    </div>
</div>
