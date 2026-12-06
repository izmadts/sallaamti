{{-- Volunteer conditions checklist (levels plan, 5-6 Dec 2026). $gate comes
     from VolunteerGate::check(); null for a visitor who is not logged in. --}}
@if (! $gate)
    <div class="mb-6 p-5 rounded-xl" style="background:#f0fdfa; border:1px solid #99f6e4">
        <p class="font-bold text-gray-800">{{ __('db.To become a volunteer') }}</p>
        <ul class="mt-2 text-sm text-gray-700 list-disc list-inside space-y-1">
            <li>{{ __('db.Reach Level 5 on Sallaamti') }}</li>
            <li>{{ __('db.Finish the 5 daily prayers challenge (40 days)') }}</li>
            <li>{{ __('db.Pass the required Quran courses') }}</li>
        </ul>
        <a href="{{ route('login') }}" class="inline-block mt-3 text-white text-sm font-semibold px-4 py-2 rounded-lg" style="background:#0d6b6b">{{ __('db.Log in to see your progress') }}</a>
    </div>
@elseif (! $gate['exempt'])
    <div class="mb-6 p-5 rounded-xl" style="background:{{ $gate['ok'] ? '#ecfdf5' : '#fffbeb' }}; border:1px solid {{ $gate['ok'] ? '#a7f3d0' : '#fde68a' }}">
        <p class="font-bold text-gray-800">{{ __('db.Conditions to apply') }} · {{ $gate['done'] }}/{{ $gate['total'] }}</p>
        <ul class="mt-3 space-y-2">
            @foreach ($gate['items'] as $i)
            <li class="flex items-start gap-3">
                <span class="mt-0.5 w-5 h-5 rounded-full flex items-center justify-center text-xs text-white flex-shrink-0" style="background:{{ $i['done'] ? '#059669' : '#d1d5db' }}">{{ $i['done'] ? '✓' : '' }}</span>
                <span class="flex-1">
                    <span class="block text-sm font-medium text-gray-800">{{ $i['label'] }}</span>
                    <span class="block text-xs text-gray-500">{{ $i['detail'] }}</span>
                </span>
                @unless ($i['done'])<a href="{{ $i['web'] }}" class="text-xs font-semibold text-teal-700 underline whitespace-nowrap">{{ __('db.Start') }}</a>@endunless
            </li>
            @endforeach
        </ul>
        @unless ($gate['ok'])
            <p class="mt-3 text-xs text-gray-600">{{ __('db.The form opens once every condition is complete.') }}</p>
        @endunless
    </div>
@endif
