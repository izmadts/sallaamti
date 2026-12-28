{{-- Owner, 29 Dec 2026: "Wrong Number" and "Not Interested" are no longer
     statuses; a lead is Closed and these are the common reasons. A tap
     writes the reason into the textarea right after this (x-ref="reason"). --}}
<div class="flex flex-wrap gap-1.5">
    @foreach (['📵 ' . __('db.Wrong number'), '🙅 ' . __('db.Not interested'), '📴 ' . __('db.Phone always off / no answer'), '💍 ' . __('db.Already married / rishta done')] as $pick)
    <button type="button" @click="$refs.reason.value = @js(trim(mb_substr($pick, 2)))"
        class="text-xs font-semibold px-2.5 py-1 rounded-full bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 hover:-translate-y-0.5 transition">{{ $pick }}</button>
    @endforeach
</div>
