@if ($dailyContent)
@php
    // English site: the English translation and reference when there is one
    // (owner, 7 Dec 2026); otherwise the Urdu.
    $en = app()->getLocale() !== 'ur' && filled($dailyContent->translation_en ?? null);
    $translation = $en ? $dailyContent->translation_en : $dailyContent->translation;
    $reference = ($en && filled($dailyContent->reference_en ?? null)) ? $dailyContent->reference_en : $dailyContent->reference;
@endphp
<div class="bg-white rounded-2xl shadow-sm border-t-4 overflow-hidden" style="border-color: var(--gold)">
    <div class="p-4 sm:p-5">
        <p class="text-[11px] font-bold uppercase tracking-widest" style="color: var(--gold)">
            {{ $dailyContent->type === 'ayah' ? '📖 ' . __('db.Ayah of the Day') : '🕌 ' . __('db.Hadith of the Day') }}
        </p>
        @if ($dailyContent->arabic_text)
        <p class="text-lg text-gray-800 mt-2 leading-relaxed" dir="rtl">{{ $dailyContent->arabic_text }}</p>
        @endif
        <div class="prose prose-sm max-w-none text-gray-700 mt-2 leading-relaxed" dir="{{ $en ? 'ltr' : 'rtl' }}">{!! $translation !!}</div>
        <p class="text-xs text-gray-400 mt-2 font-medium" dir="{{ $en ? 'ltr' : 'rtl' }}">— {{ $reference }}</p>
    </div>
</div>
@endif
