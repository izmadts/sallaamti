<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Http\Request;

class QuizAdminController extends Controller
{
    public function edit(Course $course)
    {
        $quiz = $course->quiz ?? null;
        return view('admin.quiz.edit', compact('course', 'quiz'));
    }

    public function store(Request $request, Course $course)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'passing_percentage' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $validated['course_id'] = $course->id;

        Quiz::updateOrCreate(['course_id' => $course->id], $validated);

        return redirect()->route('admin.courses.quiz.edit', $course)->with('status', 'Quiz settings saved.');
    }

    public function storeQuestion(Request $request, Quiz $quiz)
    {
        $validated = $request->validate([
            'question' => ['required', 'string'],
            'options' => ['required', 'array', 'min:2'],
            'options.*' => ['required', 'string'],
            'correct_option' => ['required', 'integer'],
        ]);

        $validated['quiz_id'] = $quiz->id;
        $validated['order'] = $quiz->questions()->max('order') + 1;

        QuizQuestion::create($validated);

        return back()->with('status', 'Question added.');
    }

    // 6 Dec 2026: questions could only be added or deleted, never corrected.
    public function updateQuestion(Request $request, QuizQuestion $question)
    {
        $validated = $request->validate([
            'question' => ['required', 'string'],
            'options' => ['required', 'array', 'min:2'],
            'options.*' => ['nullable', 'string'],
            'correct_option' => ['required', 'integer', 'min:0'],
        ]);

        // Blank option boxes are dropped; the correct answer must be one that is left.
        $options = [];
        $correct = null;
        foreach ($validated['options'] as $i => $text) {
            if (trim((string) $text) === '') {
                continue;
            }
            if ((int) $validated['correct_option'] === $i) {
                $correct = count($options);
            }
            $options[] = trim($text);
        }
        if (count($options) < 2 || $correct === null) {
            return back()->withErrors(['options' => 'Give at least two options, and pick a correct option that is not blank.']);
        }

        $question->update(['question' => $validated['question'], 'options' => $options, 'correct_option' => $correct]);

        return back()->with('status', 'Question saved.');
    }

    public function destroyQuestion(QuizQuestion $question)
    {
        $question->delete();

        // back(): a lesson quiz has no course, so the old redirect to the
        // course quiz page failed for it.
        return back()->with('status', 'Question removed.');
    }

    public function editLessonQuiz(\App\Models\Lesson $lesson)
    {
        $quiz = $lesson->quiz;
        return view('admin.quiz.edit-lesson', compact('lesson', 'quiz'));
    }

    public function storeLessonQuiz(Request $request, \App\Models\Lesson $lesson)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'passing_percentage' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $validated['lesson_id'] = $lesson->id;

        Quiz::updateOrCreate(['lesson_id' => $lesson->id], $validated);

        return redirect()->route('admin.lessons.quiz.edit', $lesson)->with('status', 'Lesson quiz settings saved.');
    }
}
