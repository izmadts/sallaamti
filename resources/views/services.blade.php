{{-- resources/views/services.blade.php · Owner, 1 Jan 2027: every service with its price on one page (payment gateway requirement).
     Prices come live from Settings / NikahPackage / QuranLiveCourse, so the page never drifts from what the admin set. --}}
@php
    $verificationFee = \App\Models\NikahProfile::feeForMaritalStatus(null);
    $packages = \App\Models\NikahPackage::public()->ordered()->get()->reject->isOneTime()->values();
    $quranCourses = \App\Models\QuranLiveCourse::where('is_published', true)->orderBy('monthly_fee')->limit(6)->get();
    $certificateFee = (int) setting('certificate_fee_default', \App\Models\Course::DEFAULT_CERTIFICATE_FEE);
    $rs = fn ($v) => 'Rs. ' . number_format((float) $v);

    $services = [];
    $services[] = ['icon' => '🛡️', 'color' => '#0d6b6b', 'name' => __('db.Nikah Profile Verification'),
        'price' => $verificationFee > 0 ? $rs($verificationFee) : __('db.Free'), 'per' => __('db.one time'),
        'text' => __('db.Our team checks every Nikah profile (identity, family contact, details) so families only meet real, serious people.'),
        'url' => route('nikah.packages')];
    foreach ($packages as $p) {
        $services[] = ['icon' => $p->icon ?: '🤝', 'color' => '#9d174d', 'name' => $p->localizedName(),
            'price' => $rs($p->price), 'per' => __('db.:days days', ['days' => $p->duration_days]),
            'text' => $p->localizedTagline() ?: __('db.A Nikah Counselor works with you personally to find and arrange suitable proposals.'),
            'url' => route('nikah.packages')];
    }
    foreach ($quranCourses as $c) {
        $services[] = ['icon' => '📖', 'color' => '#047857', 'name' => $c->title,
            'price' => $rs($c->monthly_fee), 'per' => __('db.per month'),
            'text' => __('db.Live online Quran class with a qualified teacher, in a small group.'),
            'url' => route('quran-live.show', $c)];
    }
    $services[] = ['icon' => '🎓', 'color' => '#4338ca', 'name' => __('db.Course Certificate'),
        'price' => $rs($certificateFee), 'per' => __('db.one time'),
        'text' => __('db.Islamic and Digital Skills courses are free to study. A verified certificate is issued after you pass the final test.'),
        'url' => route('courses.index')];
    $services[] = ['icon' => '💬', 'color' => '#b45309', 'name' => __('db.Family Counseling'),
        'price' => __('db.Free'), 'per' => '',
        'text' => __('db.Private sessions with a counselor for family and marriage matters, by phone or video call.'),
        'url' => route('counseling.book.start')];
    $services[] = ['icon' => '🤲', 'color' => '#be123c', 'name' => __('db.Donations'),
        'price' => __('db.Any amount'), 'per' => '',
        'text' => __('db.Support Sallaamti\'s education and welfare funds. Spending is shown on our public transparency page.'),
        'url' => url('/donate')];
@endphp
<x-guest-layout :title="__('db.Services & Prices')" :description="__('db.All Sallaamti services and their prices: Nikah verification and counselor packages, Quran Live classes, course certificates, counseling and donations.')">
    @section('title', __('db.Services & Prices: Sallaamti'))
    @section('description', __('db.All Sallaamti services and their prices.'))
    @section('canonical', url('/services'))
    @section('robots', 'index, follow')

    <section class="page-hero relative overflow-hidden flex items-center" style="min-height: 220px; background: linear-gradient(135deg, #0d6b6b 0%, #1a1a2e 100%);">
        <div class="max-w-7xl mx-auto px-4 py-14 relative z-10 text-center w-full">
            <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-2">{{ __('db.Services & Prices') }}</h1>
            <p class="text-white/70 text-sm">{{ __('db.All prices are in Pakistani Rupees. Services are delivered online.') }}</p>
        </div>
    </section>

    <section class="py-14 bg-gray-50">
        <div class="max-w-6xl mx-auto px-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                @foreach ($services as $s)
                <a href="{{ $s['url'] }}" class="block bg-white rounded-2xl shadow-sm hover:shadow-lg transition hover:-translate-y-1 overflow-hidden">
                    <div class="p-5 text-white" style="background: {{ $s['color'] }}">
                        <div class="text-3xl">{{ $s['icon'] }}</div>
                        <h2 class="font-extrabold text-lg mt-2">{{ $s['name'] }}</h2>
                        <p class="text-2xl font-extrabold mt-1">{{ $s['price'] }}
                            @if ($s['per'] !== '')<span class="text-sm font-semibold opacity-80">/ {{ $s['per'] }}</span>@endif
                        </p>
                    </div>
                    <p class="p-5 text-sm text-gray-600 leading-relaxed">{{ $s['text'] }}</p>
                </a>
                @endforeach
            </div>

            <p class="text-center text-sm text-gray-500 mt-10">
                <a href="{{ route('refund-policy') }}" class="underline hover:text-gray-800">{{ __('db.Refund & Cancellation Policy') }}</a>
                <span class="mx-2">·</span>
                <a href="{{ route('service-policy') }}" class="underline hover:text-gray-800">{{ __('db.Service Delivery Policy') }}</a>
                <span class="mx-2">·</span>
                <a href="{{ route('terms-of-service') }}" class="underline hover:text-gray-800">{{ __('db.Terms of Service') }}</a>
            </p>
        </div>
    </section>
</x-guest-layout>
