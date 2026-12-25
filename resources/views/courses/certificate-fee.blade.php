<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">🎓 {{ __('db.Certificate fee') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">
            @if (session('status'))
            <div class="rounded-lg p-4 text-sm font-semibold" style="background:#ecfdf5;color:#065f46">✅ {{ session('status') }}</div>
            @endif

            <div class="rounded-2xl p-6 text-white shadow" style="background: linear-gradient(135deg,#1a1348,#2e2190)">
                <p class="text-sm opacity-80">{{ $course->title }}</p>
                <p class="text-3xl font-extrabold mt-1">Rs {{ number_format($course->certificateFee()) }}</p>
                <p class="text-sm mt-2 opacity-90">{{ __('db.One-time fee for the final test and your certificate. The lessons stay free.') }}</p>
            </div>

            @php
                $status = $payment?->status;
            @endphp

            @if ($status === 'confirmed')
            <div class="bg-white rounded-2xl shadow-sm p-6 text-center">
                <p class="text-lg font-bold text-emerald-700">✅ {{ __('db.Your certificate fee is confirmed.') }}</p>
                <a href="{{ route('courses.show', $course) }}" class="inline-block mt-4 text-white font-semibold px-5 py-2 rounded-lg shadow hover:-translate-y-0.5 transition" style="background:#db2777">{{ __('db.Go to the final test') }}</a>
            </div>
            @elseif ($status === 'submitted')
            <div class="bg-white rounded-2xl shadow-sm p-6">
                <p class="font-bold text-amber-700">⏳ {{ __('db.Your payment is awaiting review.') }}</p>
                <p class="text-sm text-gray-600 mt-1">{{ __('db.We will notify you once it is confirmed. Then your final test opens.') }}</p>
            </div>
            @else
            @if ($status === 'rejected')
            <div class="rounded-lg p-4 text-sm" style="background:#fef2f2;color:#991b1b">
                ❌ {{ __("db.Your last payment proof wasn't accepted.") }}
                @if ($payment->rejection_reason) <span class="block mt-1">{{ $payment->rejection_reason }}</span> @endif
            </div>
            @endif

            <div class="bg-white rounded-2xl shadow-sm p-6 space-y-4">
                <p class="font-semibold text-gray-800">1. {{ __('db.Send the fee to one of these accounts') }}</p>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-sm space-y-3">
                    @forelse ($accounts as $a)
                    <div>
                        <p class="font-bold">{{ $a['label'] }}</p>
                        @if (!empty($a['number']))
                        <p class="text-gray-700 flex items-center gap-1">{{ $a['number'] }} <x-copy-button :value="$a['number']" /></p>
                        @endif
                        @if (!empty($a['iban']))
                        <p class="text-gray-700 flex items-center gap-1">{{ __('db.IBAN:') }} {{ $a['iban'] }} <x-copy-button :value="$a['iban']" /></p>
                        @endif
                        @if (!empty($a['title']))
                        <p class="text-gray-600">{{ __('db.Account Title:') }} {{ $a['title'] }}</p>
                        @endif
                    </div>
                    @empty
                    <p class="text-red-600">{{ __('db.Payment details have not been configured yet. Please contact support before sending any payment.') }}</p>
                    @endforelse
                </div>

                <p class="font-semibold text-gray-800">2. {{ __('db.Upload the payment screenshot') }}</p>
                <form method="POST" action="{{ route('courses.certificate-fee.store', $course) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <div>
                        <x-input-label value="{{ __('db.Payment method') }}" />
                        <select name="payment_method" class="border-gray-300 rounded-md w-full mt-1" required>
                            <option value="">{{ __('db.Select') }}</option>
                            <option value="jazzcash" @selected(old('payment_method') === 'jazzcash')>JazzCash</option>
                            <option value="easypaisa" @selected(old('payment_method') === 'easypaisa')>EasyPaisa</option>
                            <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>{{ __('db.Bank Transfer') }}</option>
                        </select>
                        <x-input-error :messages="$errors->get('payment_method')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label value="{{ __('db.Transaction ID (optional)') }}" />
                        <x-text-input name="payment_reference" class="w-full mt-1" value="{{ old('payment_reference') }}" />
                        <x-input-error :messages="$errors->get('payment_reference')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label value="{{ __('db.Payment screenshot') }}" />
                        <input type="file" name="payment_screenshot" accept="image/*" required class="mt-1 block w-full text-sm">
                        <x-input-error :messages="$errors->get('payment_screenshot')" class="mt-1" />
                    </div>
                    <button class="w-full text-white font-semibold px-5 py-2.5 rounded-lg shadow hover:-translate-y-0.5 transition" style="background:#4f46e5">{{ __('db.Submit payment proof') }}</button>
                </form>
            </div>
            @endif

            <a href="{{ route('courses.show', $course) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">← {{ __('db.Back to the course') }}</a>
        </div>
    </div>
</x-app-layout>
