{{-- A member's public profile (levels plan, Phase 2). What shows follows the
     member's privacy settings: MemberSocial::profile() leaves out whatever this
     viewer may not see, and never includes Nikah, counseling, worship
     challenges or donation amounts. --}}
<x-dynamic-component :component="auth()->check() ? 'app-layout' : 'guest-layout'" :title="$p['name'] . ' · Sallaamti'" description="Sallaamti member profile" :image="null">
<div dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}" class="py-8">
<div class="max-w-3xl mx-auto px-4 space-y-5">
    @if (session('status'))
        <div class="rounded-xl bg-emerald-50 text-emerald-800 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif

    @php($lvl = $p['level'])
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-center gap-4 flex-wrap">
            <div class="relative">
                <img src="{{ $p['avatar'] }}" alt="" class="w-24 h-24 rounded-full object-cover"
                     style="border:4px solid {{ $lvl['tier_color'] ?? '#e5e7eb' }}">
                @if ($lvl)
                    <span class="absolute -bottom-1 -left-1 text-xs font-bold text-white rounded-full px-2 py-0.5" style="background:{{ $lvl['tier_color'] }}; text-shadow:0 1px 2px rgba(0,0,0,.4)">{{ $lvl['number'] }}</span>
                @endif
            </div>
            <div class="flex-1 min-w-0">
                <h1 class="text-2xl font-extrabold text-gray-900">{{ $p['name'] }}</h1>
                @if ($lvl)<p class="text-sm" style="color:#065f46">{{ __('db.Level') }} {{ $lvl['number'] }} / {{ $lvl['max'] }} · {{ app()->getLocale() === 'ur' ? $lvl['name_ur'] : $lvl['name_en'] }}</p>@endif
                @if ($p['city'])<p class="text-sm text-gray-500">📍 {{ $p['city'] }}</p>@endif
                <p class="text-xs text-gray-400 mt-1">{{ __('db.Member since') }} {{ \Illuminate\Support\Carbon::parse($p['member_since'])->format('M Y') }}</p>
                <p class="text-sm text-gray-700 mt-2"><b>{{ $p['counts']['followers'] }}</b> {{ __('db.followers') }} · <b>{{ $p['counts']['following'] }}</b> {{ __('db.following') }}</p>
            </div>
        </div>
        @if ($p['bio'])<p class="mt-4 text-gray-700 whitespace-pre-line">{{ $p['bio'] }}</p>@endif

        @auth
        @unless ($p['is_me'])
        <div class="mt-4 flex gap-2 flex-wrap">
            @if ($p['is_blocked'])
                <form method="POST" action="{{ route('members.block', $member) }}">@csrf
                    <button class="rounded-xl px-4 py-2 bg-gray-100 text-gray-700 font-bold">{{ __('db.Unblock') }}</button></form>
            @else
                @if ($p['follow_status'] === 'none')
                    <form method="POST" action="{{ route('members.follow', $member) }}">@csrf
                        <button class="rounded-xl px-5 py-2 text-white font-bold" style="background:#065f46">{{ $p['follow_needs_approval'] ? __('db.Ask to follow') : __('db.Follow') }}</button></form>
                @else
                    <form method="POST" action="{{ route('members.unfollow', $member) }}">@csrf @method('DELETE')
                        <button class="rounded-xl px-5 py-2 bg-gray-100 text-gray-800 font-bold">{{ $p['follow_status'] === 'pending' ? __('db.Request sent · Cancel') : __('db.Following ✓') }}</button></form>
                @endif
                <form method="POST" action="{{ route('members.mute', $member) }}">@csrf
                    <button class="rounded-xl px-4 py-2 bg-gray-50 text-gray-600 text-sm">{{ $p['is_muted'] ? __('db.Unmute') : __('db.Mute') }}</button></form>
                <form method="POST" action="{{ route('members.block', $member) }}" onsubmit="return confirm(@js(__('db.Blocking ends following both ways. Continue?')))">@csrf
                    <button class="rounded-xl px-4 py-2 bg-gray-50 text-red-600 text-sm">{{ __('db.Block') }}</button></form>
            @endif
        </div>
        @endunless
        @if ($p['is_me'])
            <a href="{{ route('profile.edit') }}#privacy" class="inline-block mt-4 text-sm text-emerald-700 underline">{{ __('db.Profile and privacy settings') }}</a>
        @endif
        @endauth
    </div>

    @unless ($p['can_view'])
        <div class="bg-white rounded-2xl border border-gray-100 p-6 text-center text-gray-600">
            🔒 {{ __('db.Only followers can see this profile.') }}
            @guest <a href="{{ route('login') }}" class="text-emerald-700 underline">{{ __('db.Log in') }}</a> @endguest
        </div>
    @else
        @if ($p['admin_badges'])
        <div class="rounded-2xl p-5" style="background:linear-gradient(135deg,#064e3b,#065f46); color:#fff">
            <p class="text-xs opacity-80">{{ __('db.From the Sallaamti administration') }}</p>
            @foreach ($p['admin_badges'] as $b)
                <p class="text-lg font-extrabold mt-2">🎖️ {{ $b['title'] }}</p>
                @if ($b['reason'])<p class="text-sm opacity-90">{{ $b['reason'] }}</p>@endif
            @endforeach
        </div>
        @endif

        @if ($p['donor_badges'])
        <div class="rounded-2xl p-5" style="background:linear-gradient(135deg,#3f2d14,#8a6d1c); color:#fdf6e3">
            <p class="text-xs opacity-80">{{ __('db.Supporter of Sallaamti') }}</p>
            <div class="flex flex-wrap gap-2 mt-2">
                @foreach ($p['donor_badges'] as $b)<span class="rounded-full px-3 py-1 text-sm font-bold" style="background:rgba(253,230,138,.18); border:1px solid #d4a017">🏺 {{ $b['title'] }}</span>@endforeach
            </div>
        </div>
        @endif

        @if ($p['modules'])
        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <h2 class="font-bold text-gray-900 mb-3">{{ __('db.Activities') }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach ($p['modules'] as $m)<span class="rounded-full bg-emerald-50 text-emerald-800 text-sm px-3 py-1">{{ $m['label'] }}</span>@endforeach
            </div>
        </div>
        @endif

        @if ($p['certificates'])
        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <h2 class="font-bold text-gray-900 mb-3">🎓 {{ __('db.Certificates') }}</h2>
            <ul class="space-y-2">
                @foreach ($p['certificates'] as $c)
                <li class="flex items-center justify-between gap-3 rounded-xl bg-amber-50 px-3 py-2">
                    <span class="text-gray-800">{{ $c['title'] }}</span>
                    <a href="{{ $c['verify_url'] }}" target="_blank" rel="noopener" class="text-xs text-emerald-700 underline whitespace-nowrap">{{ __('db.Verify') }}</a>
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        @if ($p['badges'])
        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <h2 class="font-bold text-gray-900 mb-3">🏅 {{ __('db.Badges') }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach ($p['badges'] as $b)<span class="rounded-full bg-amber-100 text-amber-900 text-sm px-3 py-1">{{ $b['title'] }}</span>@endforeach
            </div>
        </div>
        @endif

        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <h2 class="font-bold text-gray-900 mb-3">{{ __('db.Posts') }}</h2>
            @forelse ($p['posts'] as $post)
                <a href="{{ $post['share_url'] }}" class="block border-b border-gray-100 last:border-0 py-3 hover:bg-gray-50">
                    <p class="text-gray-800 whitespace-pre-line line-clamp-4">{{ $post['body'] }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ \Illuminate\Support\Carbon::parse($post['created_at'])->diffForHumans() }} · {{ $post['reactions_count'] }} {{ __('db.reactions') }} · {{ $post['comments_count'] }} {{ __('db.comments') }}</p>
                </a>
            @empty
                <p class="text-sm text-gray-500">{{ __('db.No posts yet.') }}</p>
            @endforelse
        </div>
    @endunless
</div>
</div>
</x-dynamic-component>
