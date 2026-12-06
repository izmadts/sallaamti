{{-- Privacy and follow requests (levels plan, Phase 2). --}}
@php
    $pv = \App\Services\MemberSocial::privacy($user);
    $requests = \App\Services\MemberSocial::ready()
        ? \App\Models\User::whereIn('id', \Illuminate\Support\Facades\DB::table('member_follows')->where('followed_id', $user->id)->where('status', 'pending')->pluck('follower_id'))->get()
        : collect();
    $opts = ['everyone' => 'سب', 'followers' => 'صرف فالوورز', 'nobody' => 'کوئی نہیں'];
@endphp
<section id="privacy" dir="rtl">
    <header>
        <h2 class="text-lg font-medium text-gray-900">پروفائل اور پرائیویسی</h2>
        <p class="mt-1 text-sm text-gray-600">دوسرے ممبر آپ کی پروفائل پر کیا دیکھیں۔ نکاح، کاؤنسلنگ اور عطیات کی رقم کبھی کسی کو نہیں دکھتی۔
            <a href="{{ route('members.show', $user) }}" class="text-emerald-700 underline">اپنی پروفائل دیکھیں</a></p>
    </header>

    @if ($requests->isNotEmpty())
    <div id="follow-requests" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3">
        <p class="font-bold text-amber-900 mb-2">فالو کی درخواستیں ({{ $requests->count() }})</p>
        @foreach ($requests as $r)
        <div class="flex items-center gap-3 py-1.5">
            <a href="{{ route('members.show', $r) }}" class="flex-1 text-gray-800 hover:underline">{{ $r->name }}</a>
            <form method="POST" action="{{ route('members.follow-request', $r) }}">@csrf<input type="hidden" name="accept" value="1">
                <button class="rounded-lg px-3 py-1 text-white text-sm" style="background:#065f46">قبول</button></form>
            <form method="POST" action="{{ route('members.follow-request', $r) }}">@csrf<input type="hidden" name="accept" value="0">
                <button class="rounded-lg px-3 py-1 bg-white text-gray-700 text-sm border">رد</button></form>
        </div>
        @endforeach
    </div>
    @endif

    <form method="post" action="{{ route('profile.privacy.update') }}" class="mt-6 space-y-4">
        @csrf
        @method('patch')
        @foreach (['profile_visibility' => 'پروفائل کون دیکھے', 'photo_visibility' => 'تصویر کس کو دکھے'] as $field => $label)
        <label class="block">
            <span class="block text-sm font-medium text-gray-700">{{ $label }}</span>
            <select name="{{ $field }}" class="mt-1 block w-full rounded-lg border-gray-300">
                @foreach ($opts as $k => $t)<option value="{{ $k }}" @selected($pv[$field] === $k)>{{ $t }}</option>@endforeach
            </select>
        </label>
        @endforeach
        <label class="block">
            <span class="block text-sm font-medium text-gray-700">فالو کون کرے</span>
            <select name="follow_policy" class="mt-1 block w-full rounded-lg border-gray-300">
                <option value="everyone" @selected($pv['follow_policy'] === 'everyone')>کوئی بھی</option>
                <option value="approval" @selected($pv['follow_policy'] === 'approval')>صرف میری اجازت سے</option>
            </select>
        </label>
        <label class="flex items-center gap-2"><input type="checkbox" name="show_achievements" value="1" @checked($pv['show_achievements']) class="rounded border-gray-300 text-teal-600">
            <span class="text-sm text-gray-700">لیول، سرٹیفکیٹ اور بیجز دکھائیں</span></label>
        <label class="flex items-center gap-2"><input type="checkbox" name="show_donor_badges" value="1" @checked($pv['show_donor_badges']) class="rounded border-gray-300 text-teal-600">
            <span class="text-sm text-gray-700">عطیہ کے بیجز دکھائیں (رقم کبھی نہیں دکھتی)</span></label>
        <label class="flex items-center gap-2"><input type="checkbox" name="share_milestones" value="1" @checked($pv['share_milestones']) class="rounded border-gray-300 text-teal-600">
            <span class="text-sm text-gray-700">کورس مکمل ہونے، نئے لیول یا اعزاز پر وال پر خودکار پوسٹ (صرف جب پروفائل سب کے لیے ہو)</span></label>
        <div class="flex items-center gap-4">
            <x-primary-button>محفوظ کریں</x-primary-button>
            @if (session('status') === 'privacy-updated')<p class="text-sm text-gray-600">محفوظ ہو گیا۔</p>@endif
        </div>
    </form>
</section>
