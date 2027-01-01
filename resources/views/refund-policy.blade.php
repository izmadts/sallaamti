{{-- resources/views/refund-policy.blade.php · Owner, 1 Jan 2027 (payment gateway requirement; refund rules chosen by the owner). --}}
<x-guest-layout :title="__('db.Refund & Cancellation Policy')" :description="__('db.When Sallaamti refunds a payment, how to ask for a refund, and how long it takes.')">
    @section('title', __('db.Refund & Cancellation Policy: Sallaamti'))
    @section('description', __('db.When Sallaamti refunds a payment, how to ask for a refund, and how long it takes.'))
    @section('canonical', url('/refund-policy'))
    @section('robots', 'index, follow')

    <section class="page-hero relative overflow-hidden flex items-center" style="min-height: 220px; background: linear-gradient(135deg, #0d6b6b 0%, #1a1a2e 100%);">
        <div class="max-w-7xl mx-auto px-4 py-14 relative z-10 text-center w-full">
            <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-2">{{ __('db.Refund & Cancellation Policy') }}</h1>
            <p class="text-white/60 text-sm">{{ __('db.Last updated') }}: {{ \Illuminate\Support\Carbon::parse('2027-01-01')->locale(app()->getLocale())->translatedFormat('d F Y') }}</p>
            <nav class="flex justify-center gap-2 mt-4 text-sm text-white/50">
                <a href="{{ url('/') }}" class="hover:text-white">{{ __('db.Home') }}</a>
                <span>/</span>
                <span class="text-white">{{ __('db.Refund & Cancellation Policy') }}</span>
            </nav>
        </div>
    </section>

    <section class="py-16 bg-white">
        <div class="max-w-3xl mx-auto px-4">
            <div class="prose prose-teal max-w-none prose-headings:font-bold prose-a:text-[--teal]">

                <p>{{ __('db.Sallaamti offers digital services: online Quran classes, Islamic and Digital Skills courses, a Nikah (matrimonial) service with profile verification and Nikah Counselors, family counseling, and donations. We do not sell or ship physical goods. This policy explains when a payment is refunded.') }}</p>

                <h2>{{ __('db.1. Nikah profile verification fee') }}</h2>
                <ul>
                    <li>{{ __('db.The one-time verification fee is refunded in full if you cancel before our team starts reviewing your profile.') }}</li>
                    <li>{{ __('db.Once the verification review has started, the fee is not refundable, because the review work has been done.') }}</li>
                </ul>

                <h2>{{ __('db.2. Nikah Counselor packages') }}</h2>
                <ul>
                    <li>{{ __('db.If you cancel before your Nikah Counselor starts working for you (before any proposal is shared or arranged), the full package amount is refunded.') }}</li>
                    <li>{{ __('db.Once the counselor has started the work, the package is not refundable.') }}</li>
                </ul>

                <h2>{{ __('db.3. Quran Live classes (monthly fee)') }}</h2>
                <ul>
                    <li>{{ __('db.If you cancel before the first class of the month, that month\'s fee is refunded in full.') }}</li>
                    <li>{{ __('db.Once classes for the month have started, that month\'s fee is not refundable. You can stop before the next month and will not be charged again.') }}</li>
                </ul>

                <h2>{{ __('db.4. Course certificate fee') }}</h2>
                <ul>
                    <li>{{ __('db.The certificate fee is refunded in full if the certificate has not been issued yet. After the certificate is issued, it is not refundable.') }}</li>
                </ul>

                <h2>{{ __('db.5. Family counseling sessions') }}</h2>
                <ul>
                    <li>{{ __('db.Family counseling sessions are free, so there is nothing to refund. You can cancel or reschedule a booked session from your account.') }}</li>
                </ul>

                <h2>{{ __('db.6. Donations') }}</h2>
                <ul>
                    <li>{{ __('db.Donations are voluntary and are not refundable, except a donation made by mistake (wrong amount or paid twice), which we refund when you tell us within 7 days.') }}</li>
                </ul>

                <h2>{{ __('db.7. Duplicate or wrong payments') }}</h2>
                <p>{{ __('db.If you were charged twice, paid the wrong amount, or paid for a service you could not receive because of a fault on our side, we refund the extra or full amount.') }}</p>

                <h2>{{ __('db.8. How to ask for a refund') }}</h2>
                <ul>
                    <li>{{ __('db.Contact us with your name, registered phone or email, the service, the payment date and the transaction reference.') }}</li>
                    <li>{{ __('db.We reply within 3 working days. An approved refund is sent back to the same payment method (card, bank account or mobile wallet) within 7 to 14 working days. Card refunds may take longer to show, depending on your bank.') }}</li>
                </ul>

                <p>
                    {{ __('db.Refund requests:') }}
                    <a href="mailto:{{ setting('site_email') }}">{{ setting('site_email') }}</a>
                    @if (setting('social_whatsapp') || setting('site_phone'))
                    {{ __('db.or') }} <a href="{{ whatsapp_link() }}">{{ setting('social_whatsapp') ?: setting('site_phone') }}</a>
                    @endif
                    @if (setting('site_address'))
                    <br>{{ __('db.Our Address') }}: {{ setting('site_address') }}
                    @endif
                </p>
            </div>
        </div>
    </section>
</x-guest-layout>
