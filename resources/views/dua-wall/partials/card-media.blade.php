{{-- Wall v2 media block (owner 26 Dec 2026): full width, no black bars, swipe with dots, tap to enlarge.
     $media = $item->mediaItems(); $single / $video / $poster for older single-file posts. --}}
@php
    $url = fn ($p) => \Illuminate\Support\Facades\Storage::url($p);
    // One item in the media list (a single video or photo, e.g. every BK5 Short):
    // show it as the single video/photo, otherwise nothing was drawn (fix 26 Dec 2026).
    if (count($media) === 1) {
        $first = $media[0];
        if (($first['type'] ?? 'image') === 'video') {
            $video = $first['path'];
        } elseif (empty($video)) {
            $single = $first['path'];
        }
    }
@endphp
@if (count($media) > 1)
<div class="relative bg-gray-100" data-carousel data-dbl-react>
    <div class="flex overflow-x-auto snap-x snap-mandatory no-scrollbar aspect-[4/3]" data-carousel-track>
        @foreach ($media as $m)
        <div class="flex-shrink-0 w-full h-full snap-center">
            @if ($m['type'] === 'video')
            <video src="{{ $url($m['path']) }}" controls playsinline muted preload="metadata" class="w-full h-full object-cover bg-black"></video>
            @else
            {{-- Whole picture visible (text on designs is never cut); its own blurred copy fills the sides. --}}
            <div class="relative w-full h-full overflow-hidden">
                <img src="{{ $url($m['path']) }}" alt="" aria-hidden="true" loading="lazy" class="absolute inset-0 w-full h-full object-cover blur-2xl scale-110 opacity-60">
                <img src="{{ $url($m['path']) }}" alt="{{ $alt ?? '' }}" loading="lazy" decoding="async" data-lightbox class="relative w-full h-full object-contain cursor-zoom-in wall-fade">
            </div>
            @endif
        </div>
        @endforeach
    </div>
    <div class="absolute top-3 end-3 text-[11px] font-semibold text-white bg-black/50 rounded-full px-2 py-0.5" data-carousel-count>1/{{ count($media) }}</div>
    <div class="absolute bottom-2 inset-x-0 flex justify-center gap-1.5" data-carousel-dots>
        @foreach ($media as $i => $m)
        <span class="w-1.5 h-1.5 rounded-full {{ $i === 0 ? 'bg-white' : 'bg-white/50' }}"></span>
        @endforeach
    </div>
</div>
@elseif (!empty($video))
<video src="{{ $url($video) }}" @if (!empty($poster)) poster="{{ $url($poster) }}" @endif controls playsinline muted preload="metadata" class="w-full max-h-[34rem] bg-black"></video>
@elseif (!empty($single))
<div class="bg-gray-100" data-dbl-react>
    <img src="{{ $url($single) }}" alt="{{ $alt ?? '' }}" loading="lazy" decoding="async" data-lightbox class="w-full h-auto max-h-[36rem] object-cover cursor-zoom-in wall-fade">
</div>
@endif
