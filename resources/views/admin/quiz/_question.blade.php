{{-- One quiz question with Edit (6 Dec 2026: questions could only be added or deleted) and Delete. --}}
<div class="border rounded p-3">
    <div class="flex justify-between items-start gap-3">
        <div>
            <p class="font-medium text-sm">{{ $q->question }}</p>
            <ul class="text-xs text-gray-500 mt-1 list-disc list-inside">
                @foreach ($q->options as $i => $opt)
                <li class="{{ $i === $q->correct_option ? 'text-green-600 font-medium' : '' }}">{{ $opt }} {{ $i === $q->correct_option ? '(correct)' : '' }}</li>
                @endforeach
            </ul>
        </div>
        <form method="POST" action="{{ route('admin.quiz.questions.destroy', $q) }}" onsubmit="return confirm('Delete this question?')">
            @csrf @method('DELETE')
            <button class="text-xs text-red-600">Delete</button>
        </form>
    </div>
    <details class="mt-2">
        <summary class="text-xs text-teal-700 font-semibold cursor-pointer select-none">Edit</summary>
        <form method="POST" action="{{ route('admin.quiz.questions.update', $q) }}" class="space-y-3 mt-3">
            @csrf @method('PUT')
            <div>
                <x-input-label value="Question" />
                <textarea name="question" rows="2" class="border-gray-300 rounded-md w-full mt-1" required>{{ $q->question }}</textarea>
            </div>
            <div class="grid grid-cols-2 gap-3">
                @foreach (array_pad($q->options, max(4, count($q->options)), '') as $i => $opt)
                <div>
                    <x-input-label value="Option {{ $i + 1 }}" />
                    <x-text-input name="options[]" class="w-full mt-1" :value="$opt" :required="$i < 2" />
                </div>
                @endforeach
            </div>
            <div>
                <x-input-label value="Correct Option" />
                <select name="correct_option" class="border-gray-300 rounded-md w-full mt-1" required>
                    @foreach (array_pad($q->options, max(4, count($q->options)), '') as $i => $opt)
                    <option value="{{ $i }}" {{ $i === $q->correct_option ? 'selected' : '' }}>Option {{ $i + 1 }}</option>
                    @endforeach
                </select>
            </div>
            <x-primary-button>Save Question</x-primary-button>
        </form>
    </details>
</div>
