<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\ImageOptimizer;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CourseAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = Course::withCount([
            'lessons',
            'enrollments',
            'enrollments as completed_count' => fn ($q) => $q->whereNotNull('completed_at'),
            'certificates',
        ])->latest();

        if ($request->filled('track')) {
            $query->where('track', $request->track);
        }
        // Audit C2 (25 Dec 2026): find a course quickly.
        if ($request->input('state') === 'live') {
            $query->where('is_published', true)->whereNotNull('completion_approved_at');
        } elseif ($request->input('state') === 'draft') {
            $query->where(fn ($q) => $q->where('is_published', false)->orWhereNull('completion_approved_at'));
        }
        if ($request->filled('q')) {
            $query->where(fn ($q) => $q->where('title', 'like', '%' . $request->q . '%')->orWhere('category', 'like', '%' . $request->q . '%'));
        }

        $courses = $query->paginate(20)->withQueryString();

        return view('admin.courses.index', compact('courses'));
    }

    // Audit C1 (25 Dec 2026): going live took two separate switches (Publish
    // and "completion approved"); with only Publish on, students could not
    // finish the course or get the certificate. One button does both.
    public function goLive(Course $course)
    {
        abort_unless($course->lessons()->exists(), 422, 'Add at least one lesson first.');
        $course->forceFill([
            'is_published' => true,
            'completion_approved_at' => $course->completion_approved_at ?? now(),
            'completion_approved_by' => $course->completion_approved_by ?? auth()->id(),
        ])->save();

        return back()->with('status', '"' . $course->title . '" is live: students can join, finish and get the certificate.');
    }

    public function takeOffline(Course $course)
    {
        $course->forceFill(['is_published' => false])->save();

        return back()->with('status', '"' . $course->title . '" is hidden from students (enrolled students keep their progress).');
    }

    public function create()
    {
        return view('admin.courses.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validateCourse($request);
        $validated['slug'] = Str::slug($validated['title']) . '-' . Str::random(5);
        $validated['created_by'] = Auth::id();
        $validated['is_published'] = $request->has('is_published');

        if ($request->hasFile('thumbnail')) {
            $validated['thumbnail'] = ImageOptimizer::store($request->file('thumbnail'), 'courses/thumbnails', 'public', maxDimension: 1200, quality: 82);
        }

        Course::create($validated);

        return redirect()->route('admin.courses.index')->with('status', 'Course created.');
    }

    public function edit(Course $course)
    {
        return view('admin.courses.edit', compact('course'));
    }

    public function update(Request $request, Course $course)
    {
        $validated = $this->validateCourse($request);
        $validated['is_published'] = $request->has('is_published');

        // Completion approval: only for a course that has lessons.
        $approve = $request->boolean('completion_approved') && $course->lessons()->exists();
        if ($approve && !$course->completion_approved_at) {
            $course->forceFill(['completion_approved_at' => now(), 'completion_approved_by' => auth()->id()]);
        } elseif (!$approve && $course->completion_approved_at) {
            $course->forceFill(['completion_approved_at' => null, 'completion_approved_by' => null]);
        }

        if ($request->hasFile('thumbnail')) {
            if ($course->thumbnail) {
                Storage::disk('public')->delete($course->thumbnail);
            }
            $validated['thumbnail'] = ImageOptimizer::store($request->file('thumbnail'), 'courses/thumbnails', 'public', maxDimension: 1200, quality: 82);
        }

        $course->update($validated);

        return redirect()->route('admin.courses.index')->with('status', 'Course updated.');
    }

    public function destroy(Course $course)
    {
        $course->delete();
        return back()->with('status', 'Course deleted.');
    }

    public function show(Course $course)
    {
        $course->load('lessons');
        return view('admin.courses.show', compact('course'));
    }

    private function validateCourse(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'track' => ['required', 'in:quran,skills'],
            // Digital Skills certificate fee in Rs (empty = site default, 0 = free).
            'certificate_fee' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'level' => ['nullable', 'string', 'max:50'],
            'min_age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'max_age' => ['nullable', 'integer', 'min:1', 'max:120', 'gte:min_age'],
            'thumbnail' => ['nullable', 'image', 'max:2048'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $validated['description'] = HtmlSanitizer::clean($validated['description'] ?? null);

        return $validated;
    }

    // Lessons
    public function createLesson(Course $course)
    {
        return view('admin.lessons.create', compact('course'));
    }

    public function storeLesson(Request $request, Course $course)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'video_url' => ['nullable', 'url'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,ppt,pptx,zip', 'max:10240'],
            'order' => ['nullable', 'integer'],
        ]);

        $validated['course_id'] = $course->id;
        $validated['order'] = $validated['order'] ?? ($course->lessons()->max('order') + 1);
        $validated['content'] = HtmlSanitizer::clean($validated['content'] ?? null);

        if ($request->hasFile('file')) {
            $validated['file_path'] = $request->file('file')->store('lessons/files', 'public');
            $validated['file_name'] = $request->file('file')->getClientOriginalName();
        }
        unset($validated['file']);

        Lesson::create($validated);

        return redirect()->route('admin.courses.show', $course)->with('status', 'Lesson added.');
    }

    public function editLesson(Lesson $lesson)
    {
        return view('admin.lessons.edit', compact('lesson'));
    }

    public function updateLesson(Request $request, Lesson $lesson)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'video_url' => ['nullable', 'url'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,ppt,pptx,zip', 'max:10240'],
            'remove_file' => ['nullable', 'boolean'],
            'order' => ['nullable', 'integer'],
        ]);

        if ($request->hasFile('file')) {
            if ($lesson->file_path) {
                Storage::disk('public')->delete($lesson->file_path);
            }
            $validated['file_path'] = $request->file('file')->store('lessons/files', 'public');
            $validated['file_name'] = $request->file('file')->getClientOriginalName();
        } elseif ($request->boolean('remove_file') && $lesson->file_path) {
            Storage::disk('public')->delete($lesson->file_path);
            $validated['file_path'] = null;
            $validated['file_name'] = null;
        }
        unset($validated['file'], $validated['remove_file']);
        $validated['content'] = HtmlSanitizer::clean($validated['content'] ?? null);

        $lesson->update($validated);

        return redirect()->route('admin.courses.show', $lesson->course)->with('status', 'Lesson updated.');
    }

    public function destroyLesson(Lesson $lesson)
    {
        $course = $lesson->course;

        if ($lesson->file_path) {
            Storage::disk('public')->delete($lesson->file_path);
        }

        $lesson->delete();
        return redirect()->route('admin.courses.show', $course)->with('status', 'Lesson deleted.');
    }
}
