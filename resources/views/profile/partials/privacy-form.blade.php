{{-- Privacy and follow requests (levels plan, Phase 2). --}}
@php
    $pv = \App\Services\MemberSocial::privacy($user);
    $requests = \App\Services\MemberSocial::ready()
        ? \App\Models\User::whereIn('id', \Illuminate\Support\Facades\DB::table('member_follows')->where('followed_id', $user->id)->where('status', 'pending')->pluck('follower_id'))->get()
        : collect();
    $opts = ['everyone' => __('db.Everyone'), 'followers' => __('db.Only followers'), 'nobody' => __('db.Nobody')];
@endphp
<section id="privacy" dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}">
    <header>
        <h2 class="text-lg font-medium text-gray-900">{{ __('db.Profile and privacy') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('db.Choose what other members see on your profile. Nikah, counseling and donation amounts are never shown to anyone.') }}
            <a href="{{ route('members.show', $user) }}" class="text-emerald-700 underline">{{ __('db.See my profile') }}</a></p>
    </header>

    @if ($requests->isNotEmpty())
    <div id="follow-requests" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3">
        <p class="font-bold text-amber-900 mb-2">{{ __('db.Follow requests') }} ({{ $requests->count() }})</p>
        @foreach ($requests as $r)
        <div class="flex items-center gap-3 py-1.5">
            <a href="{{ route('members.show', $r) }}" class="flex-1 text-gray-800 hover:underline">{{ $r->name }}</a>
            <form method="POST" action="{{ route('members.follow-request', $r) }}">@csrf<input type="hidden" name="accept" value="1">
                <button class="rounded-lg px-3 py-1 text-white text-sm" style="background:#065f46">{{ __('db.Accept') }}</button></form>
            <form method="POST" action="{{ route('members.follow-request', $r) }}">@csrf<input type="hidden" name="accept" value="0">
                <button class="rounded-lg px-3 py-1 bg-white text-gray-700 text-sm border">{{ __('db.Decline') }}</button></form>
        </div>
        @endforeach
    </div>
    @endif

    <form method="post" action="{{ route('profile.privacy.update') }}" class="mt-6 space-y-4">
        @csrf
        @method('patch')
        @foreach (['profile_visibility' => __('db.Who can see my profile'), 'photo_visibility' => __('db.Who can see my photo')] as $field => $label)
        <label class="block">
            <span class="block text-sm font-medium text-gray-700">{{ $label }}</span>
            <select name="{{ $field }}" class="mt-1 block w-full rounded-lg border-gray-300">
                @foreach ($opts as $k => $t)<option value="{{ $k }}" @selected($pv[$field] === $k)>{{ $t }}</option>@endforeach
            </select>
        </label>
        @endforeach
        <label class="block">
            <span class="block text-sm font-medium text-gray-700">{{ __('db.Who can follow me') }}</span>
            <select name="follow_policy" class="mt-1 block w-full rounded-lg border-gray-300">
                <option value="everyone" @selected($pv['follow_policy'] === 'everyone')>{{ __('db.Anyone') }}</option>
                <option value="approval" @selected($pv['follow_policy'] === 'approval')>{{ __('db.Only with my approval') }}</option>
            </select>
        </label>
        <label class="flex items-center gap-2"><input type="checkbox" name="show_achievements" value="1" @checked($pv['show_achievements']) class="rounded border-gray-300 text-teal-600">
            <span class="text-sm text-gray-700">{{ __('db.Show my level, certificates and badges') }}</span></label>
        <label class="flex items-center gap-2"><input type="checkbox" name="show_donor_badges" value="1" @checked($pv['show_donor_badges']) class="rounded border-gray-300 text-teal-600">
            <span class="text-sm text-gray-700">{{ __('db.Show my donor badges (the amount is never shown)') }}</span></label>
        <label class="flex items-center gap-2"><input type="checkbox" name="share_milestones" value="1" @checked($pv['share_milestones']) class="rounded border-gray-300 text-teal-600">
            <span class="text-sm text-gray-700">{{ __('db.Post on the Wall when I finish a course, reach a new level or get a badge (only when everyone can see my profile)') }}</span></label>
        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('db.Save') }}</x-primary-button>
            @if (session('status') === 'privacy-updated')<p class="text-sm text-gray-600">{{ __('db.Saved.') }}</p>@endif
        </div>
    </form>
</section>
