{{-- Wall v2 action bar (owner 26 Dec 2026): reaction summary, one react button (tap = default, hold or ⌄ = all
     reactions), comments, WhatsApp share, save; then a two-comment preview. Keeps the data-* hooks of wall-scripts.
     Needs: $model, $reactUrl, $threadId, $commentsUrl, $shareUrl, $shareText, $saveUrl, $defaultReaction --}}
@php
    $types = \App\Models\Reaction::TYPES;
    $mine = auth()->check() ? $model->reactionTypeBy(auth()->user()) : null;
    $summary = \App\Support\WallText::reactionSummary($model->reactions);
    $previews = $model->preview_comments ?? collect();
    $commentsCount = $model->comments_count ?? 0;
    $mainType = $mine ?: $defaultReaction;
@endphp

<div class="flex items-center justify-between text-xs text-gray-500 mt-3 px-0.5" data-react-summary-row>
    <span class="flex items-center gap-1 {{ $summary['count'] ? '' : 'invisible' }}" data-react-summary>
        <span data-react-emojis>{{ implode('', $summary['emojis']) }}</span>
        <span class="reaction-total">{{ $summary['count'] ?: '' }}</span>
    </span>
    <span class="flex items-center gap-3">
    @if ($commentsCount)
    @if (!empty($detail))
    <span>{{ __('db.:count comments', ['count' => $commentsCount]) }}</span>
    @else
    <a href="{{ $permalink }}#comments" class="hover:underline">{{ __('db.:count comments', ['count' => $commentsCount]) }}</a>
    @endif
    @endif
    {{-- Report (W1, 29 Dec 2026): not on one's own post. --}}
    @php
        $reportType = $model instanceof \App\Models\DuaRequest ? 'dua' : 'post';
        $ownerId = $reportType === 'dua' ? $model->user_id : $model->author_id;
    @endphp
    @auth
    @if ((int) $ownerId !== (int) auth()->id())
    <button type="button" data-report data-type="{{ $reportType }}" data-id="{{ $model->id }}" class="text-gray-400 hover:text-red-600" title="{{ __('db.Report') }}">🚩 <span class="sr-only sm:not-sr-only">{{ __('db.Report') }}</span></button>
    @endif
    @endauth
    </span>
</div>

<div class="mt-2 pt-1.5 border-t border-gray-100 grid grid-cols-4 gap-1 text-[13px] font-semibold text-gray-600">
    @auth
    <div class="relative" data-reaction-group x-data="{ open: false, t: null }" @mouseleave="open = false">
        <button type="button" data-react data-react-main data-url="{{ $reactUrl }}" data-type="{{ $mainType }}" data-default="{{ $defaultReaction }}"
            @touchstart.passive="t = setTimeout(() => open = true, 450)" @touchend="clearTimeout(t)" @contextmenu.prevent="open = true"
            class="reaction-btn w-full flex items-center justify-center gap-1.5 py-2 rounded-lg hover:bg-gray-50 transition {{ $mine ? 'text-[--teal]' : '' }}">
            <span data-react-icon class="text-base">{{ $types[$mainType][0] }}</span>
            <span data-react-label>{{ __('db.' . $types[$mainType][1]) }}</span>
        </button>
        <button type="button" @click="open = !open" class="absolute -top-1 end-0 text-[10px] text-gray-400 px-1" aria-label="{{ __('db.More reactions') }}">⌄</button>
        <div x-show="open" x-transition.origin.bottom @click.outside="open = false" x-cloak
            class="absolute bottom-full mb-2 start-0 z-20 flex gap-1 bg-white rounded-full shadow-lg border border-gray-100 px-2 py-1.5">
            @foreach ($types as $type => [$emoji, $label])
            <button type="button" data-react data-url="{{ $reactUrl }}" data-type="{{ $type }}" @click="open = false" title="{{ __('db.' . $label) }}"
                class="reaction-btn text-2xl leading-none p-1 rounded-full hover:scale-125 transition-transform {{ $mine === $type ? 'bg-teal-50' : '' }}">{{ $emoji }}</button>
            @endforeach
        </div>
    </div>
    @else
    <a href="{{ route('login') }}" class="flex items-center justify-center gap-1.5 py-2 rounded-lg hover:bg-gray-50">{{ $types[$defaultReaction][0] }} {{ __('db.' . $types[$defaultReaction][1]) }}</a>
    @endauth

    <button type="button" data-comments-toggle data-thread-id="{{ $threadId }}" data-comments-url="{{ $commentsUrl }}"
        class="flex items-center justify-center gap-1.5 py-2 rounded-lg hover:bg-gray-50 transition">
        💬 <span>{{ __('db.Comment') }}</span><span class="hidden" data-comments-count>{{ $commentsCount }}</span>
    </button>

    <a href="https://wa.me/?text={{ rawurlencode($shareText . "\n" . $shareUrl) }}" target="_blank" rel="noopener"
        class="flex items-center justify-center gap-1.5 py-2 rounded-lg hover:bg-gray-50 transition">
        <span style="color:#25D366">●</span> {{ __('db.Share') }}
    </a>

    <div class="flex items-center justify-center">
        <x-save-button :model="$model" :save-url="$saveUrl" />
    </div>
</div>

@if ($previews->isNotEmpty() && empty($detail))
<div class="mt-2 space-y-2" data-comment-preview data-thread-id="{{ $threadId }}">
    @foreach ($previews as $c)
    <div class="flex items-start gap-2">
        <img src="{{ $c->user?->avatarUrl() }}" alt="" loading="lazy" class="w-7 h-7 rounded-full object-cover flex-shrink-0">
        <div class="bg-gray-50 rounded-2xl px-3 py-1.5 min-w-0">
            <p class="text-xs font-semibold text-gray-800">{{ $c->user?->name }}</p>
            <p class="text-[13px] text-gray-700 break-words line-clamp-2">{{ $c->body }}</p>
        </div>
    </div>
    @endforeach
    @if ($commentsCount > $previews->count())
    <a href="{{ $permalink }}#comments" class="block text-xs font-semibold text-gray-500 hover:underline ps-9">
        {{ __('db.View all :count comments', ['count' => $commentsCount]) }}
    </a>
    @endif
</div>
@endif
@if (!empty($detail))
<div id="comments" data-comments-container data-thread-id="{{ $threadId }}" data-loaded="1" class="mt-3 scroll-mt-20">
    @include('dua-wall.partials.comment-thread', ['commentable' => $model, 'comments' => $model->comments])
</div>
@else
<div data-comments-container data-thread-id="{{ $threadId }}" class="hidden mt-3"></div>
@endif
