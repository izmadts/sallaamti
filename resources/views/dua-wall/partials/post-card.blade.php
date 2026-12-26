@php
    $displayName = $post->author->name ?? __('db.Sallaamti Team');
    $media = $post->mediaItems();
    $long = \App\Support\WallText::isLong($post->body);
    $detail = $detail ?? false;
    $permalink = route('wall.post.show', $post);
    if ($detail) { $long = false; }
@endphp
<article class="bg-white sm:rounded-2xl shadow-sm border-y sm:border border-gray-100 overflow-hidden -mx-4 sm:mx-0" data-wall-card data-permalink="{{ $permalink }}" @if ($detail) data-detail @endif>
    <header class="flex items-center gap-3 px-4 pt-4">
        <img src="{{ asset('images/sallaamti-logo.png') }}" alt="" class="w-10 h-10 rounded-full object-contain bg-white ring-2 ring-amber-100 flex-shrink-0 p-0.5">
        <div class="min-w-0 flex-1">
            <p class="font-semibold text-sm text-gray-900 truncate flex items-center gap-1.5">
                {{ $displayName }}
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-teal-50 text-[--teal]">{{ __('db.Sallaamti') }}</span>
            </p>
            <p class="text-xs text-gray-400">
                <a href="{{ $permalink }}" class="hover:underline">{{ ($post->published_at ?? $post->created_at)->diffForHumans() }}</a>
                @if ($post->is_pinned) · <span class="text-amber-700 font-semibold">📌 {{ __('db.Pinned') }}</span>@endif
            </p>
        </div>
    </header>

    <div class="px-4 pt-2.5 pb-3" x-data="{ more: false }" data-dbl-react data-open-post>
        @if ($post->title)
        <h3 class="font-bold text-[16px] text-gray-900 leading-7">@if ($detail){{ $post->title }}@else<a href="{{ $permalink }}" class="hover:underline">{{ $post->title }}</a>@endif</h3>
        @endif
        <div class="text-[15px] leading-7 text-gray-800 whitespace-pre-line break-words mt-0.5" @if ($long) :class="more ? '' : 'line-clamp-6'" @endif>{!! \App\Support\WallText::render($post->body) !!}</div>
        @if ($long)
        <button type="button" class="text-sm font-semibold text-gray-500 hover:underline mt-1" @click="more = !more" x-text="more ? '{{ __('db.Show less') }}' : '{{ __('db.Read more') }}'">{{ __('db.Read more') }}</button>
        @endif

        @if ($post->event_at)
        <p class="text-xs font-semibold mt-2" style="color: var(--teal)">🗓️ {{ $post->event_at->translatedFormat('d M Y, g:i A') }}</p>
        @endif

        @if (!empty($post->tags))
        <div class="flex flex-wrap gap-1.5 mt-2">
            @foreach ($post->tags as $tag)
            <a href="{{ route('wall.index', ['tag' => $tag]) }}" class="wall-tag">#{{ $tag }}</a>
            @endforeach
        </div>
        @endif

        @if ($post->isPoll())
        @php
            $myVote = auth()->check() ? $post->myPollVote(auth()->id()) : null;
            $pollResults = $post->pollResults();
            $hasVoted = $myVote !== null;
        @endphp
        <div class="mt-3" data-poll data-vote-url="{{ route('wall.post.vote', $post) }}" data-voted="{{ $hasVoted ? '1' : '0' }}">
            @foreach ($pollResults as $option)
            <button type="button" data-vote-option data-index="{{ $option['index'] }}"
                {{ auth()->check() ? '' : 'disabled' }}
                class="poll-option w-full relative overflow-hidden rounded-lg border mb-2 text-left text-sm font-medium px-3 py-2 transition {{ $myVote === $option['index'] ? 'border-teal-400 bg-teal-50/40' : 'border-gray-200 hover:border-gray-300' }} {{ auth()->check() ? '' : 'cursor-not-allowed opacity-60' }}">
                <div class="poll-fill absolute inset-y-0 left-0 bg-teal-100 transition-all" style="width: {{ $hasVoted ? $option['percentage'] : 0 }}%"></div>
                <div class="relative flex justify-between items-center gap-2">
                    <span>{{ $option['label'] }}</span>
                    <span class="poll-pct text-xs text-gray-500 font-semibold {{ $hasVoted ? '' : 'hidden' }}">{{ $option['percentage'] }}%</span>
                </div>
            </button>
            @endforeach
            <p class="text-xs text-gray-400 poll-total">
                {{ __('db.:count votes', ['count' => collect($pollResults)->sum('votes')]) }}
                @unless (auth()->check())
                · <a href="{{ route('login') }}" class="underline">{{ __('db.Log in to vote') }}</a>
                @endunless
            </p>
        </div>
        @endif

    </div>

    @if (count($media) || $post->video || $post->photo)
    @include('dua-wall.partials.card-media', ['media' => $media, 'video' => count($media) ? null : $post->video, 'poster' => $post->photo, 'single' => (count($media) || $post->video) ? null : $post->photo, 'alt' => $post->title])
    @endif

    <div class="px-4 pb-3">
        @include('dua-wall.partials.card-actions', [
            'model' => $post,
            'reactUrl' => route('wall.post.react', $post),
            'threadId' => 'post-' . $post->id,
            'commentsUrl' => route('wall.post.comments', $post),
            'shareUrl' => route('wall.post.show', $post),
            'shareText' => $post->title ?: \Illuminate\Support\Str::limit($post->body, 120),
            'saveUrl' => route('wall.post.save', $post),
            'defaultReaction' => 'like',
            'permalink' => $permalink,
            'detail' => $detail,
        ])
    </div>
</article>
