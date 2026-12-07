@php
    $share = 'https://wa.me/?text=' . rawurlencode('میں «' . $challenge->title . '» میں شامل ہوں، آپ بھی آئیں: ' . $challenge->shareUrl());
    $days = $participant?->days_done ?? 0;
    $target = max(1, $challenge->target_days);
    $checkedToday = $participant && $participant->checkedInOn($now->copy()->startOfDay());
    $open = $challenge->isWindowOpen($now);
@endphp
<x-guest-layout :title="$challenge->title . ' | Sallaamti'" :description="\Illuminate\Support\Str::limit($challenge->description ?: $challenge->title, 155)">
    @push('schema')
    <meta property="og:image" content="{{ $challenge->coverUrl() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    @endpush
    <section class="py-8 md:py-14" style="background:#fdfbf5" dir="rtl">
        <div class="max-w-5xl mx-auto px-4">
            <nav class="text-sm text-gray-400 mb-5"><a href="{{ route('challenges.index') }}" style="color:#065f46">چیلنج</a> / {{ $challenge->title }}</nav>
            <div class="grid md:grid-cols-2 gap-6 items-start">
                <div class="rounded-2xl overflow-hidden shadow-sm" style="background:#022c22">
                    @if ($challenge->coverUrl())
                        <img src="{{ $challenge->coverUrl() }}" alt="{{ $challenge->title }}" class="w-full object-cover">
                    @endif
                    <div style="padding:16px; color:#fdf6e3; display:flex; justify-content:space-around; text-align:center">
                        <div><div style="font-size:26px; font-weight:800; color:#e9c46a">{{ number_format($counters['joined']) }}</div><div style="font-size:13px">شامل</div></div>
                        <div><div style="font-size:26px; font-weight:800; color:#e9c46a">{{ number_format($counters['today']) }}</div><div style="font-size:13px">آج کا ٹک</div></div>
                        <div><div style="font-size:26px; font-weight:800; color:#e9c46a">{{ $challenge->target_days }}</div><div style="font-size:13px">دن کا ہدف</div></div>
                    </div>
                </div>
                <div>
                    <h1 class="text-2xl md:text-4xl font-bold mb-4" style="color:#065f46; line-height:1.8; font-family:'Noto Nastaliq Urdu', serif">{{ $challenge->title }}</h1>
                    @if ($challenge->description)
                        <p class="text-gray-600 mb-4" style="line-height:2">{{ $challenge->description }}</p>
                    @endif
                    @if ($challenge->why_text)
                        <div class="rounded-xl mb-4" style="background:#fff8e6; border:1px solid #f0d48a; padding:14px">
                            <p style="color:#3f3a2a; line-height:2; font-size:18px">«{{ $challenge->why_text }}»</p>
                            @if ($challenge->why_ref)<p style="color:#8a6d1c; font-size:13px; margin-top:4px">{{ $challenge->why_ref }}</p>@endif
                        </div>
                    @endif
                    @if ($challenge->windowLabelUr())
                        <p class="text-sm mb-4" style="color:#065f46">⏰ ٹک کا وقت: {{ $challenge->windowLabelUr() }} (روز ایک بار)</p>
                    @endif

                    <div class="flex flex-col gap-3" style="max-width:440px">
                    @guest
                        <a href="{{ route('register') }}" class="font-semibold text-white rounded-xl text-center" style="background:#065f46; padding:14px">شامل ہونے کے لیے رجسٹر کریں (مفت)</a>
                        <a href="{{ route('login') }}" class="font-semibold rounded-xl text-center" style="border:2px solid #065f46; color:#065f46; padding:12px">پہلے سے اکاؤنٹ ہے؟ لاگ ان کریں</a>
                    @else
                        @if (! $participant)
                            <p class="text-sm text-gray-500">نیت: یہ عمل صرف اللہ کی رضا کے لیے۔</p>
                            <form method="POST" action="{{ route('challenges.join', $challenge) }}">@csrf
                                <button type="submit" class="w-full font-semibold text-white rounded-xl" style="background:#065f46; padding:14px">میں شامل ہوں</button>
                            </form>
                        @else
                            <div class="rounded-xl" style="background:#ecfdf5; border:1px solid #a7f3d0; padding:14px">
                                <p style="color:#065f46; font-weight:700">آپ کا سفر: {{ $days }} / {{ $target }} دن · لگاتار: {{ $participant->liveStreak($now) }} دن</p>
                                {{-- Total days towards the target (they need not be in a row). --}}
                                <div style="height:8px; border-radius:6px; background:#d1fae5; margin-top:10px; overflow:hidden">
                                    <div style="height:8px; background:#d4a017; width:{{ min(100, round(100 * $days / $target)) }}%"></div>
                                </div>
                                {{-- Each day by its real date (owner, 7 Dec 2026): ✓ ticked, ✗ missed, today. --}}
                                <div style="display:flex; flex-wrap:wrap; gap:5px; margin-top:10px; direction:rtl">
                                    @foreach ($participant->calendar($now) as $day)
                                        @php
                                            $bg = ['done' => '#d4a017', 'today_done' => '#d4a017', 'missed' => '#fee2e2', 'today' => '#ffffff'][$day['state']];
                                        @endphp
                                        <span title="{{ \Illuminate\Support\Carbon::parse($day['date'])->format('d M') }}"
                                              style="width:22px; height:22px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:11px; background:{{ $bg }}; border:{{ str_starts_with($day['state'], 'today') ? '2px solid #065f46' : '1px solid #e5e7eb' }}; color:{{ $day['state'] === 'missed' ? '#dc2626' : '#1f2a1f' }}">{{ in_array($day['state'], ['done', 'today_done'], true) ? '✓' : ($day['state'] === 'missed' ? '✗' : '') }}</span>
                                    @endforeach
                                </div>
                                <p style="font-size:11px; color:#6b7280; margin-top:6px">✓ ٹک لگا · ✗ رہ گیا · گول دائرہ: آج</p>
                                @if ($participant->completed_at)<p style="color:#8a6d1c; margin-top:8px">ماشاءاللہ! ہدف مکمل۔</p>@endif
                            </div>
                            @if ($checkedToday)
                                <p class="rounded-xl text-center" style="background:#f3f4f6; padding:14px; color:#065f46">آج کا ٹک لگ چکا ہے ✓ کل پھر ملیں گے</p>
                            @elseif ($open)
                                <form method="POST" action="{{ route('challenges.checkin', $challenge) }}">@csrf
                                    <button type="submit" class="w-full font-semibold rounded-xl" style="background:#d4a017; color:#1f2a1f; padding:14px">{{ $challenge->checkinLabel() }}</button>
                                </form>
                                <p class="text-xs text-gray-400 text-center">اللہ دیکھ رہا ہے، سچائی ہی اصل کامیابی ہے۔</p>
                            @else
                                <p class="rounded-xl text-center" style="background:#f3f4f6; padding:14px; color:#6b7280">ٹک کا وقت: {{ $challenge->windowLabelUr() }}</p>
                            @endif
                        @endif
                    @endguest
                        <a href="{{ $challenge->whatsappGroupUrl() }}" target="_blank" rel="noopener" class="font-semibold rounded-xl text-center" style="background:#128c7e; color:#fff; padding:12px"><i class="fab fa-whatsapp"></i> واٹس ایپ گروپ جوائن کریں · Join WhatsApp group</a>
                        <a href="{{ $share }}" target="_blank" rel="noopener" class="font-semibold rounded-xl text-center" style="background:#25d366; color:#fff; padding:12px">واٹس ایپ پر دوستوں کو بلائیں</a>
                        <a href="{{ \App\Models\Challenge::playUrl('challenge_page') }}" target="_blank" rel="noopener" class="font-semibold rounded-xl text-center" style="border:2px solid #d4a017; color:#8a6d1c; padding:12px">سلامتی ایپ ڈاؤن لوڈ کریں (گوگل پلے)</a>
                    </div>
                </div>
            </div>

            @php
                $rulesUr = $challenge->rulesList('ur');
                $rulesEn = $challenge->rulesList('en');
                $group = $challenge->whatsappGroupUrl();
                $social = \App\Models\Challenge::socialLinks();
                $icons = [
                    'whatsapp_channel' => ['fab fa-whatsapp', '#25D366', 'WhatsApp Channel'],
                    'facebook' => ['fab fa-facebook-f', '#1877F2', 'Facebook'],
                    'instagram' => ['fab fa-instagram', '#E1306C', 'Instagram'],
                    'youtube' => ['fab fa-youtube', '#FF0000', 'YouTube'],
                    'tiktok' => ['fab fa-tiktok', '#000000', 'TikTok'],
                ];
            @endphp
            @if ($rulesUr || $rulesEn)
                <div class="grid md:grid-cols-2 gap-4 mt-8">
                    @if ($rulesUr)
                        <div class="rounded-2xl bg-white" style="border:1px solid #e5e7eb; padding:18px">
                            <h2 class="font-bold mb-3" style="color:#065f46; font-size:20px">چیلنج کے اصول</h2>
                            <ol style="list-style:decimal; padding-right:20px; line-height:2; color:#374151">
                                @foreach ($rulesUr as $rule)<li>{{ $rule }}</li>@endforeach
                            </ol>
                        </div>
                    @endif
                    @if ($rulesEn)
                        <div class="rounded-2xl bg-white" dir="ltr" style="border:1px solid #e5e7eb; padding:18px">
                            <h2 class="font-bold mb-3" style="color:#065f46; font-size:20px">Challenge rules</h2>
                            <ol style="list-style:decimal; padding-left:20px; line-height:1.8; color:#374151">
                                @foreach ($rulesEn as $rule)<li>{{ $rule }}</li>@endforeach
                            </ol>
                        </div>
                    @endif
                </div>
            @endif

            <div class="rounded-2xl mt-6 text-center" style="background:#022c22; color:#fdf6e3; padding:20px">
                @if ($group)
                    <a href="{{ $group }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 font-semibold rounded-xl" style="background:#25d366; color:#fff; padding:12px 22px">
                        <i class="fab fa-whatsapp text-xl"></i> واٹس ایپ گروپ میں شامل ہوں · Join the WhatsApp group
                    </a>
                @endif
                <p class="mt-4 mb-3" style="font-size:14px">ہمیں فالو کریں · Follow us</p>
                <div class="flex justify-center flex-wrap gap-3">
                    @foreach ($social as $key => $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $icons[$key][2] }}" title="{{ $icons[$key][2] }}"
                           class="inline-flex items-center justify-center rounded-full" style="width:44px; height:44px; background:{{ $icons[$key][1] }}; color:#fff">
                            <i class="{{ $icons[$key][0] }}"></i>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
</x-guest-layout>
