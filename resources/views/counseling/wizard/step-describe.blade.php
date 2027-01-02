<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('db.Book a Family Counseling Session') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">

                <x-wizard-progress :steps="$steps" :titles="$stepTitles" :current="$step" />

                @if ($errors->any())
                <div class="mb-4 p-4 bg-red-50 text-red-700 rounded">
                    <ul class="list-disc list-inside text-sm">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <h3 class="font-semibold text-gray-700 mb-1">{{ __('db.Tell us a bit more') }}</h3>
                <p class="text-sm text-gray-500 mb-4">{{ __('db.A short summary helps your counselor prepare. You can share more detail during the session.') }}</p>

                @php
                    $minWords = \App\Rules\MinWords::COUNSELING;
                    $minUrgent = \App\Rules\MinWords::COUNSELING_URGENT;
                @endphp
                <form method="POST" action="{{ route('counseling.book.step.save', 'describe') }}" class="space-y-4"
                    x-data="{ text: @js(old('description', $data['description'] ?? '')), urgent: @js((bool) old('is_urgent', $data['is_urgent'] ?? false)), get min() { return this.urgent ? {{ $minUrgent }} : {{ $minWords }} }, get words() { return this.text.trim() === '' ? 0 : this.text.trim().split(/[\s\u060C\u06D4,.!?؛]+/).filter(w => w).length } }">
                    @csrf

                    <div>
                        <x-input-label for="subject" :value="__('db.Subject')" />
                        <x-text-input id="subject" name="subject" type="text" class="w-full mt-1" :value="old('subject', $data['subject'] ?? '')" required />
                    </div>

                    <div>

                        <x-input-label for="description" :value="__('db.Explain your problem in detail')" />
                        <p class="text-xs text-gray-500 mt-1">{{ __('db.What is happening, since when, who is involved and what you have tried. At least :min words, in Urdu or English.', ['min' => $minWords]) }}</p>
                        <textarea id="description" name="description" rows="9" required x-model="text"
                            class="border-gray-300 rounded-md shadow-sm w-full mt-1">{{ old('description', $data['description'] ?? '') }}</textarea>
                        <p class="text-sm font-semibold mt-1" :style="words >= min ? 'color:#059669' : 'color:#b91c1c'">
                            <span x-text="words"></span> / <span x-text="min">{{ $minWords }}</span> {{ __('db.words') }}
                            <span x-show="words < min">· {{ __('db.Write a little more') }}</span>
                            <span x-show="words >= min">✓</span>
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <input type="checkbox" id="is_anonymous" name="is_anonymous" value="1" {{ old('is_anonymous', $data['is_anonymous'] ?? false) ? 'checked' : '' }} class="rounded">
                        <x-input-label for="is_anonymous" :value="__('db.Keep my identity anonymous to the counselor')" />
                    </div>

                    <div class="flex items-center gap-2 bg-red-50 border border-red-100 rounded-lg p-3">
                        <input type="checkbox" id="is_urgent" name="is_urgent" value="1" x-model="urgent" {{ old('is_urgent', $data['is_urgent'] ?? false) ? 'checked' : '' }} class="rounded text-red-600">
                        <x-input-label for="is_urgent" :value="'🚨 ' . __('db.This is urgent, or a safety concern')" class="text-red-700" />
                    </div>
                    <p class="text-xs text-gray-400 -mt-2">{{ __('db.Flagging this moves your request to the top of the queue. If you are in immediate danger, please contact local emergency services first.') }}</p>

                    <div class="flex justify-between pt-2">
                        <a href="{{ route('counseling.book.step', 'category') }}" class="btn-base text-gray-600 border border-gray-300 px-4 py-2 rounded-md hover:bg-gray-50">← {{ __('db.Back') }}</a>
                        <x-primary-button>{{ __('db.Next') }} →</x-primary-button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
