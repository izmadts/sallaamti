<x-guest-layout :title="'ٹرینڈ اور چیلنج | Sallaamti'" :description="'سلامتی کے چیلنج: فجر باجماعت، قرآن، خاندان اور سیکھنے کی اچھی عادتیں، مل کر۔'">
    @push('schema')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    @endpush
    <section class="py-8 md:py-14" style="background:#fdfbf5" dir="rtl">
        <div class="max-w-5xl mx-auto px-4">
            <h1 class="text-2xl md:text-4xl font-bold mb-2" style="color:#065f46; line-height:1.8; font-family:'Noto Nastaliq Urdu', serif">ٹرینڈ اور چیلنج</h1>
            <p class="text-gray-600 mb-6" style="line-height:2">اچھی عادتیں، مل کر۔ شامل ہوں، روز ٹک لگائیں اور دوستوں کو بلائیں۔</p>
            <div class="grid md:grid-cols-2 gap-6">
                @forelse ($challenges as $c)
                    @php($n = $c->counters())
                    <a href="{{ route('challenges.show', $c) }}" class="rounded-2xl overflow-hidden shadow-sm block" style="background:#022c22; color:#fdf6e3">
                        @if ($c->coverUrl())<img src="{{ $c->coverUrl() }}" alt="{{ $c->title }}" class="w-full object-cover">@endif
                        <div style="padding:16px">
                            <p style="font-size:22px; font-weight:700; color:#e9c46a; line-height:1.8">{{ $c->title }}</p>
                            <p style="font-size:14px">شامل: {{ number_format($n['joined']) }} · آج: {{ number_format($n['today']) }} · ہدف: {{ $c->target_days }} دن</p>
                        </div>
                    </a>
                @empty
                    <p class="text-gray-500">جلد نئے چیلنج آ رہے ہیں۔</p>
                @endforelse
            </div>
        </div>
    </section>
</x-guest-layout>
