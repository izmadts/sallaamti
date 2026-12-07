{{-- Ask from Alim/Mufti (redesigned 7 Dec 2026): mobile first; answers are
     written in the rich text editor so the member reads a well formatted
     answer (headings, bold, lists, links). --}}
<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">❓ Ask from Alim/Mufti</h2>
    </x-slot>

    @php $activeStatus = $status ?? 'pending'; @endphp
    <style>
        .qa-answer h1 { font-size: 1.15rem; font-weight: 700; margin: .5rem 0; }
        .qa-answer ul { list-style: disc; padding-inline-start: 1.25rem; margin: .4rem 0; }
        .qa-answer ol { list-style: decimal; padding-inline-start: 1.25rem; margin: .4rem 0; }
        .qa-answer blockquote { border-inline-start: 3px solid #0d6b6b; padding-inline-start: .75rem; color: #374151; margin: .5rem 0; }
        .qa-answer a { color: #0d6b6b; text-decoration: underline; }
        .qa-answer p, .qa-answer div { margin: .25rem 0; }
    </style>

    <div class="max-w-4xl mx-auto space-y-4">
        {{-- Tabs with counts --}}
        <div class="grid grid-cols-3 gap-2 sm:gap-3">
            @foreach (['pending' => ['⏳', 'Pending', $stats['pending'], '#b45309'], 'answered' => ['✅', 'Answered', $stats['answered'], '#047857'], 'all' => ['📚', 'All', $stats['total'], '#374151']] as $s => [$icon, $label, $count, $color])
            <a href="{{ route('admin.questions.index', ['status' => $s]) }}"
               class="rounded-xl p-3 sm:p-4 text-center transition {{ $activeStatus === $s ? 'bg-white shadow ring-2 ring-teal-600' : 'bg-white/70 hover:bg-white shadow-sm' }}">
                <p class="text-xl sm:text-2xl font-extrabold" style="color: {{ $color }}">{{ $count }}</p>
                <p class="text-[11px] sm:text-xs text-gray-500 font-semibold uppercase tracking-wide">{{ $icon }} {{ $label }}</p>
            </a>
            @endforeach
        </div>

        {{-- Search --}}
        <form method="GET" class="flex gap-2">
            <input type="hidden" name="status" value="{{ $activeStatus }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search questions and answers…"
                   class="flex-1 rounded-xl border-gray-300 text-sm focus:border-teal-600 focus:ring-teal-600">
            <button class="rounded-xl px-4 text-sm font-semibold text-white" style="background:#0d6b6b">Search</button>
        </form>

        @forelse ($questions as $question)
        <article class="bg-white rounded-2xl shadow-sm overflow-hidden">
            {{-- Asker --}}
            <div class="flex items-center gap-3 px-4 pt-4">
                <div class="w-10 h-10 rounded-full flex items-center justify-center text-white font-bold flex-shrink-0" style="background:#0d6b6b">
                    {{ mb_strtoupper(mb_substr($question->asker?->name ?? '?', 0, 1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-gray-800 truncate">
                        @if ($question->asker)
                            <a href="{{ route('admin.users.show', $question->asker) }}" class="hover:underline">{{ $question->asker->name }}</a>
                            <span class="text-gray-400 font-normal">#{{ $question->asker->id }}</span>
                        @else
                            <span class="text-red-500">Deleted account</span>
                        @endif
                    </p>
                    <p class="text-xs text-gray-400 truncate">
                        {{ $question->created_at->diffForHumans() }} · {{ $question->created_at->format('d M Y, h:i A') }}
                        @if ($question->asker && ($question->asker->phone || $question->asker->email)) · {{ $question->asker->phone ?: $question->asker->email }}@endif
                    </p>
                </div>
                <span class="text-[11px] font-bold px-2.5 py-1 rounded-full flex-shrink-0 {{ $question->status === 'answered' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ $question->status === 'answered' ? 'Answered' : 'Pending' }}
                </span>
            </div>

            {{-- Question --}}
            <div class="px-4 py-3">
                <p class="text-base sm:text-lg font-semibold text-gray-900 leading-relaxed break-words" dir="auto">{{ $question->question }}</p>
            </div>

            {{-- Answer shown --}}
            @if ($question->status === 'answered')
            <div class="mx-4 mb-3 rounded-xl p-3 sm:p-4" style="background:#f0fdfa; border:1px solid #99f6e4">
                @if ($question->canonical)
                    <p class="text-sm text-gray-700">🔗 Linked to: <span class="font-semibold" dir="auto">"{{ $question->canonical->question }}"</span></p>
                @else
                    <div class="qa-answer text-sm text-gray-800 leading-relaxed" dir="auto">{!! \App\Models\Question::toHtml($question->answer) !!}</div>
                @endif
                <p class="text-xs text-gray-500 mt-2">
                    Answered {{ $question->answered_at?->diffForHumans() }}@if ($question->answeredBy) by {{ $question->answeredBy->name }}@endif
                </p>
            </div>
            @endif

            {{-- Actions --}}
            <div class="border-t border-gray-100 px-4 py-3 space-y-3">
                @if (! $question->canonical)
                <details @if ($question->status !== 'answered') open @endif>
                    <summary class="cursor-pointer list-none text-sm font-semibold text-teal-700">
                        {{ $question->status === 'answered' ? '✏️ Edit the answer' : '✍️ Write the answer' }}
                    </summary>
                    <form method="POST" action="{{ route('admin.questions.answer', $question) }}" class="mt-2 space-y-2">
                        @csrf
                        <input id="answer-{{ $question->id }}" type="hidden" name="answer" value="{{ $question->answer }}">
                        <trix-editor input="answer-{{ $question->id }}" class="bg-white text-sm" dir="auto"
                                     placeholder="Write a clear answer. Use headings, bold and lists; add Quran or hadith references."></trix-editor>
                        <div class="flex justify-end">
                            <button class="rounded-xl px-5 py-2 text-sm font-bold text-white bg-green-600 hover:bg-green-700">
                                {{ $question->status === 'answered' ? 'Save changes' : 'Publish answer' }}
                            </button>
                        </div>
                    </form>
                </details>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2">
                    @if ($question->status !== 'answered' && $answerable->isNotEmpty())
                    <details class="flex-1 min-w-[12rem]">
                        <summary class="cursor-pointer list-none text-sm text-teal-700">🔗 Same as an answered question?</summary>
                        <form method="POST" action="{{ route('admin.questions.link', $question) }}" class="mt-2 flex flex-col sm:flex-row gap-2">
                            @csrf
                            <select name="canonical_question_id" required class="flex-1 rounded-lg border-gray-300 text-sm">
                                <option value="">Pick a question…</option>
                                @foreach ($answerable as $existing)
                                <option value="{{ $existing->id }}">{{ \Illuminate\Support\Str::limit($existing->question, 70) }}</option>
                                @endforeach
                            </select>
                            <button class="rounded-lg px-4 py-2 text-sm font-semibold text-white" style="background:#0d6b6b">Link</button>
                        </form>
                    </details>
                    @else
                    <span></span>
                    @endif
                    <form method="POST" action="{{ route('admin.questions.destroy', $question) }}" onsubmit="return confirm('Permanently delete this question? This cannot be undone.')">
                        @csrf @method('DELETE')
                        <button class="text-xs text-red-500 hover:text-red-700 hover:underline">🗑 Delete</button>
                    </form>
                </div>
            </div>
        </article>
        @empty
        <div class="bg-white rounded-2xl shadow-sm p-10 text-center text-gray-500">
            <p class="text-3xl mb-2">🕊️</p>
            No questions here.
        </div>
        @endforelse

        {{ $questions->links() }}
    </div>
</x-admin-layout>
