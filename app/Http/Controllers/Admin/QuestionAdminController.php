<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Notifications\QuestionAnswered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class QuestionAdminController extends Controller
{
    public function index(Request $request)
    {
        $stats = [
            'total' => Question::count(),
            'pending' => Question::pending()->count(),
            'answered' => Question::answered()->count(),
        ];

        $status = $request->get('status', 'pending');
        $query = Question::with(['asker', 'canonical', 'answeredBy'])->latest();
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($request->filled('q')) {
            $query->where(fn ($w) => $w->where('question', 'like', '%' . $request->q . '%')->orWhere('answer', 'like', '%' . $request->q . '%'));
        }

        $questions = $query->paginate(20)->withQueryString();

        // For the "link to existing" picker — every already-answered,
        // non-duplicate question, so admin can attach a new duplicate to it.
        $answerable = Question::publiclyVisible()->orderByDesc('answered_at')->limit(200)->get();

        return view('admin.questions.index', compact('questions', 'stats', 'status', 'answerable'));
    }

    public function answer(Request $request, Question $question)
    {
        // Written in the rich text editor (owner, 7 Dec 2026): bold, lists,
        // headings and links, cleaned of anything unsafe.
        $request->validate(['answer' => ['required', 'string', 'max:20000']]);
        $answer = \App\Support\HtmlSanitizer::clean($request->answer);
        if (trim(strip_tags($answer)) === '') {
            return back()->withErrors(['answer' => 'Please write the answer.']);
        }
        $wasAnswered = $question->status === 'answered';

        $question->update([
            'answer' => $answer,
            'answered_by' => Auth::id(),
            'answered_at' => now(),
            'status' => 'answered',
            'canonical_question_id' => null,
        ]);

        // Tell the member the first time; an edit to a published answer is quiet.
        if (! $wasAnswered) {
            $question->asker?->notify(new QuestionAnswered($question));
        }

        return back()->with('status', $wasAnswered ? 'Answer updated.' : 'Question answered and is now public.');
    }

    public function linkToExisting(Request $request, Question $question)
    {
        $validated = $request->validate([
            'canonical_question_id' => ['required', 'integer', 'exists:questions,id'],
        ]);

        abort_if((int) $validated['canonical_question_id'] === $question->id, 422, 'A question can\'t be linked to itself.');

        $canonical = Question::publiclyVisible()->findOrFail($validated['canonical_question_id']);

        $question->update([
            'canonical_question_id' => $canonical->id,
            'status' => 'answered',
            'answered_by' => Auth::id(),
            'answered_at' => now(),
        ]);

        $question->asker->notify(new QuestionAnswered($question));

        return back()->with('status', 'Linked to the existing answer.');
    }

    public function destroy(Question $question)
    {
        $question->delete();

        return back()->with('status', 'Question deleted.');
    }
}
