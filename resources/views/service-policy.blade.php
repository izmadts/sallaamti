{{-- resources/views/service-policy.blade.php · Owner, 1 Jan 2027: how Sallaamti's services are delivered (payment gateway asks for a Shipping/Service policy; nothing is shipped). --}}
<x-guest-layout :title="__('db.Service Delivery Policy')" :description="__('db.How and when Sallaamti delivers its online services after you pay.')">
    @section('title', __('db.Service Delivery Policy: Sallaamti'))
    @section('description', __('db.How and when Sallaamti delivers its online services after you pay.'))
    @section('canonical', url('/service-policy'))
    @section('robots', 'index, follow')

    <section class="page-hero relative overflow-hidden flex items-center" style="min-height: 220px; background: linear-gradient(135deg, #0d6b6b 0%, #1a1a2e 100%);">
        <div class="max-w-7xl mx-auto px-4 py-14 relative z-10 text-center w-full">
            <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-2">{{ __('db.Service Delivery Policy') }}</h1>
            <p class="text-white/60 text-sm">{{ __('db.Last updated') }}: {{ \Illuminate\Support\Carbon::parse('2027-01-01')->locale(app()->getLocale())->translatedFormat('d F Y') }}</p>
            <nav class="flex justify-center gap-2 mt-4 text-sm text-white/50">
                <a href="{{ url('/') }}" class="hover:text-white">{{ __('db.Home') }}</a>
                <span>/</span>
                <span class="text-white">{{ __('db.Service Delivery Policy') }}</span>
            </nav>
        </div>
    </section>

    <section class="py-16 bg-white">
        <div class="max-w-3xl mx-auto px-4">
            <div class="prose prose-teal max-w-none prose-headings:font-bold prose-a:text-[--teal]">

                <p>{{ __('db.All Sallaamti services are delivered online through sallaamti.com, the Sallaamti app, phone, WhatsApp and video calls. We do not ship physical products, so there are no shipping charges or delivery addresses.') }}</p>

                <h2>{{ __('db.When a service starts') }}</h2>
                <ul>
                    <li><strong>{{ __('db.Nikah profile verification') }}:</strong> {{ __('db.our team starts the review within 2 working days of a confirmed payment and tells you the result by app notification, email or WhatsApp.') }}</li>
                    <li><strong>{{ __('db.Nikah Counselor packages') }}:</strong> {{ __('db.your Nikah Counselor contacts you within 2 working days and works with you for the package period shown on the Services page.') }}</li>
                    <li><strong>{{ __('db.Quran Live classes') }}:</strong> {{ __('db.after admission and the monthly fee, you get your class group, teacher and class link. Classes run on the days and times shown for the course.') }}</li>
                    <li><strong>{{ __('db.Courses and certificates') }}:</strong> {{ __('db.courses open right away in your account. A paid certificate is issued online within 3 working days of a confirmed payment and passing the final test.') }}</li>
                    <li><strong>{{ __('db.Family counseling') }}:</strong> {{ __('db.sessions take place by phone or video call at the booked time.') }}</li>
                    <li><strong>{{ __('db.Donations') }}:</strong> {{ __('db.you get a confirmation once the donation is received. Spending is shown on our public transparency page.') }}</li>
                </ul>

                <h2>{{ __('db.If something does not arrive') }}</h2>
                <p>{{ __('db.If a service does not start in the time above, contact us. If we cannot deliver it, you get a refund as described in our') }} <a href="{{ route('refund-policy') }}">{{ __('db.Refund & Cancellation Policy') }}</a>.</p>

                <p>
                    <a href="mailto:{{ setting('site_email') }}">{{ setting('site_email') }}</a>
                    @if (setting('social_whatsapp') || setting('site_phone'))
                    · <a href="{{ whatsapp_link() }}">{{ setting('social_whatsapp') ?: setting('site_phone') }}</a>
                    @endif
                    @if (setting('site_address'))
                    <br>{{ __('db.Our Address') }}: {{ setting('site_address') }}
                    @endif
                </p>
            </div>
        </div>
    </section>
</x-guest-layout>
