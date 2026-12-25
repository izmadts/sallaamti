{{-- Teacher: one student (owner, 25 Dec 2026 audit: this view was missing, so opening a
     student from "My Students" gave a 500 error). Everything about the student on one page. --}}
<x-teacher-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('teacher.students.index') }}" class="text-indigo-700 hover:underline">← {{ __('db.My Students') }}</a>
            <span class="text-gray-300">/</span>
            <span class="font-semibold text-gray-800">{{ $student->admission?->student_name ?? $student->user?->name }}</span>
        </div>
    </x-slot>

    @php $a = $student->admission; @endphp
    <div class="max-w-5xl mx-auto space-y-4">

        <div class="bg-white rounded-xl shadow-sm p-4 sm:p-6 border-l-4 border-indigo-600">
            <div class="flex flex-wrap justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold text-gray-800">{{ $a?->student_name ?? $student->user?->name }}</h2>
                    <p class="text-sm text-gray-500 mt-1">
                        {{ $a?->student_age ? $a->student_age . ' ' . __('db.yrs') : '' }}
                        {{ $a?->student_gender ? '· ' . ucfirst($a->student_gender) : '' }}
                        {{ $a?->city_state ? '· ' . $a->city_state : '' }}{{ $a?->country ? ', ' . $a->country : '' }}
                    </p>
                    <p class="text-sm text-gray-500">
                        {{ __('db.Guardian') }}: {{ $a?->guardian_name ?: '—' }}
                        @if ($a?->whatsapp_number) · <a href="https://wa.me/{{ preg_replace('/\D+/', '', $a->whatsapp_number) }}" target="_blank" class="text-green-700 font-semibold hover:underline">WhatsApp</a>@endif
                    </p>
                </div>
                <div class="text-sm text-right">
                    <p class="font-semibold text-indigo-800">{{ $group->group_name }}</p>
                    <p class="text-gray-500">{{ $group->course?->title }}</p>
                    <p class="text-gray-500">🗓️ {{ implode(', ', (array) ($group->class_days ?? [])) ?: '—' }} · {{ $group->class_time }}</p>
                    <p class="text-gray-400 text-xs">{{ __('db.Joined') }} {{ $student->joined_date ? \Illuminate\Support\Carbon::parse($student->joined_date)->format('d M Y') : '—' }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 mt-4">
                <a href="{{ route('teacher.groups.show', $group) }}" class="text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 px-4 py-2 rounded-lg">📝 {{ __('db.Add test or monthly report') }}</a>
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-4">
            <div class="bg-white rounded-xl shadow-sm p-4">
                <h3 class="font-semibold text-gray-700 mb-3">🏅 {{ __('db.Tests') }} ({{ $assessments->count() }})</h3>
                @forelse ($assessments as $t)
                    <div class="flex justify-between items-center py-2 border-b last:border-0 text-sm">
                        <div>
                            <p class="font-medium">{{ ucwords(str_replace('_', ' ', $t->type)) }}</p>
                            <p class="text-xs text-gray-500">{{ $t->assessment_date?->format('d M Y') }}{{ $t->remarks ? ' · ' . $t->remarks : '' }}</p>
                        </div>
                        <span class="font-bold text-indigo-700">{{ rtrim(rtrim(number_format($t->score, 1), '0'), '.') }}% · {{ $t->grade }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-400">{{ __('db.No tests yet.') }}</p>
                @endforelse
            </div>

            <div class="bg-white rounded-xl shadow-sm p-4">
                <h3 class="font-semibold text-gray-700 mb-3">📊 {{ __('db.Monthly reports') }} ({{ $progressReports->count() }})</h3>
                @forelse ($progressReports as $r)
                    <div class="py-2 border-b last:border-0 text-sm">
                        <div class="flex justify-between">
                            <p class="font-medium">{{ $r->month }}</p>
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800">{{ ucwords(str_replace('_', ' ', $r->overall_rating)) }}</span>
                        </div>
                        <p class="text-xs text-gray-500">{{ __('db.Attended') }} {{ $r->classes_attended }}/{{ $r->classes_total }}{{ $r->quran_progress ? ' · ' . $r->quran_progress : '' }}</p>
                        @if ($r->teacher_comments)<p class="text-xs text-gray-600 mt-1">{{ $r->teacher_comments }}</p>@endif
                    </div>
                @empty
                    <p class="text-sm text-gray-400">{{ __('db.No monthly report yet.') }}</p>
                @endforelse
            </div>
        </div>

        @if ($a)
        <div class="bg-white rounded-xl shadow-sm p-4">
            <h3 class="font-semibold text-gray-700 mb-3">💬 {{ __('db.Messages with the family') }}</h3>
            <div class="space-y-2 max-h-80 overflow-y-auto mb-3">
                @forelse ($a->messages as $m)
                    <div class="text-sm rounded-lg px-3 py-2 {{ (int) $m->sender_id === (int) auth()->id() ? 'bg-indigo-50 ml-8' : 'bg-gray-50 mr-8' }}">
                        <p>{{ $m->message }}</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">{{ $m->created_at?->format('d M, h:i A') }}</p>
                    </div>
                @empty
                    <p class="text-sm text-gray-400">{{ __('db.No messages yet.') }}</p>
                @endforelse
            </div>
            <form method="POST" action="{{ route('teacher.students.message', $student) }}" class="flex gap-2">
                @csrf
                <input name="message" required maxlength="2000" class="flex-1 border-gray-300 rounded-lg text-sm" placeholder="{{ __('db.Write to the student or guardian…') }}">
                <button class="text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 px-4 py-2 rounded-lg">{{ __('db.Send') }}</button>
            </form>
        </div>
        @endif
    </div>
</x-teacher-layout>
