@php
    $anon = $dua->is_anonymous || ! $dua->user;
    $displayName = $dua->is_anonymous ? __('db.A Sallaamti member') : ($dua->user->name ?? __('db.A Sallaamti member'));
    $media = $dua->mediaItems();
    $kindIcon = ['general' => '💬', 'milestone' => '🏅'][$dua->kind ?? 'dua'] ?? '🤲';
    $kindLabel = match ($dua->kind ?? 'dua') { 'general' => null, 'milestone' => __('db.Milestone'), default => __('db.Dua request') };
    $long = \App\Support\WallText::isLong($dua->body);
    $detail = $detail ?? false;
    $permalink = route('wall.dua.show', $dua);
    if ($detail) { $long = false; }
@endphp
<article class="bg-white sm:rounded-2xl shadow-sm border-y sm:border border-gray-100 overflow-hidden -mx-4 sm:mx-0" data-wall-card data-permalink="{{ $permalink }}" @if ($detail) data-detail @endif>
    <header class="flex items-center gap-3 px-4 pt-4">
        @if ($anon)
        <div class="w-10 h-10 rounded-full flex items-center justify-center text-lg flex-shrink-0 bg-teal-50">{{ $kindIcon }}</div>
        @else
        <a href="{{ route('members.show', $dua->user_id) }}" class="flex-shrink-0">
            <img src="{{ $dua->user?->avatarUrl() ?? 'https://ui-avatars.com/api/?name=S&background=94a3b8&color=fff' }}" alt="" loading="lazy" class="w-10 h-10 rounded-full object-cover ring-2 ring-teal-50">
        </a>
        @endif
        <div class="min-w-0 flex-1">
            @if ($anon)
            <p class="font-semibold text-sm text-gray-900 truncate">{{ $displayName }}</p>
            @else
            <a href="{{ route('members.show', $dua->user_id) }}" class="font-semibold text-sm text-gray-900 hover:underline truncate block">{{ $displayName }}</a>
            @endif
            <p class="text-xs text-gray-400"><a href="{{ $permalink }}" class="hover:underline" title="{{ $dua->created_at->translatedFormat('d M Y, g:i A') }}">{{ $dua->created_at->diffForHumans() }}</a>@if ($kindLabel) · {{ $kindIcon }} {{ $kindLabel }}@endif</p>
        </div>
    </header>

    <div class="px-4 pt-2.5 pb-3" x-data="{ more: false }" data-dbl-react data-open-post>
        <div class="text-[15px] leading-7 text-gray-800 whitespace-pre-line break-words" @if ($long) :class="more ? '' : 'line-clamp-6'" @endif>{!! \App\Support\WallText::render($dua->body) !!}</div>
        @if ($long)
        <button type="button" class="text-sm font-semibold text-gray-500 hover:underline mt-1" @click="more = !more" x-text="more ? '{{ __('db.Show less') }}' : '{{ __('db.Read more') }}'">{{ __('db.Read more') }}</button>
        @endif
    </div>

    @if (count($media) || $dua->image)
    @include('dua-wall.partials.card-media', ['media' => $media, 'single' => count($media) ? null : $dua->image, 'alt' => ''])
    @endif

    <div class="px-4 pb-3">
        @include('dua-wall.partials.card-actions', [
            'model' => $dua,
            'reactUrl' => route('wall.react', $dua),
            'threadId' => 'dua-' . $dua->id,
            'commentsUrl' => route('wall.comments', $dua),
            'shareUrl' => route('wall.dua.show', $dua),
            'shareText' => \Illuminate\Support\Str::limit($dua->body, 120),
            'saveUrl' => route('wall.save', $dua),
            'defaultReaction' => ($dua->kind ?? 'dua') === 'dua' ? 'ameen' : 'like',
            'permalink' => $permalink,
            'detail' => $detail,
        ])
    </div>
</article>
