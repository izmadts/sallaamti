<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

// Owner (5 Dec 2026): bilingual Quran courses with a PDF and a quiz per
// lesson and a final test (three courses; two para-by-para Do's / Don'ts
// courses added 9 Dec 2026). Built from database/data/courses/<slug>/course.json:
// every verse comes from Quran.com (Urdu: Fateh Muhammad Jalandhari, English:
// Saheeh International) and every hadith carries its Sunnah.com number and link.
//
// The courses are created hidden: not published and not approved for
// completion. A scholar reviews them in Admin > Courses, then the admin
// publishes and approves. Run once on deploy:
//   php artisan db:seed --class=QuranCoursesSeeder --force
// Safe to re-run: text and PDFs are refreshed; quizzes are only rewritten while
// nobody has attempted them.
class QuranCoursesSeeder extends Seeder
{
    // Raise when the cover images in database/data/courses change.
    private const COVER_VERSION = 'v2';

    private const COURSES = [
        'tawheed-quran-ki-roshni-mein' => ['category' => 'Aqeedah'],
        'quran-ke-ahkam-kya-karein-kya-na-karein' => ['category' => 'Quran Ahkam'],
        'adab-e-quran' => ['category' => 'Quran Adab'],
        // Owner (9 Dec 2026): every command and every prohibition in the
        // Quran, para by para (451 and 229 verses, reviewed verse by verse).
        'quran-ke-ahkam-kya-karein-para-ba-para' => ['category' => 'Quran Ahkam'],
        'quran-ki-mamnuat-kya-na-karein-para-ba-para' => ['category' => 'Quran Ahkam'],
        // Owner (25 Dec 2026, new Quran courses one by one): Al-Fatihah and the
        // last ten surahs recited in Salah.
        'namaz-ki-suraton-ka-tarjuma' => ['category' => 'Quran Tarjuma'],
        'ramazan-aur-roza-quran-ki-roshni-mein' => ['category' => 'Ibadat'],
        'quran-mein-nikah-aur-khandan' => ['category' => 'Nikah & Family'],
        'quran-ki-duain' => ['category' => 'Duas'],
        'quran-ke-alfaz-samjhein' => ['category' => 'Quran Tarjuma'],
        'luqman-ki-naseehatein' => ['category' => 'Tarbiyat'],
        'surah-hujurat-akhlaq-aur-muashra' => ['category' => 'Akhlaq'],
        'qasas-ul-quran-pichli-qaumon-ke-waqiat' => ['category' => 'Qasas-ul-Quran'],
        'juz-amma-mukhtasar-tafseer' => ['category' => 'Tafseer'],
        'bachon-ke-liye-chhoti-suratein-hifz' => ['category' => 'Kids'],
    ];

    public function run(): void
    {
        $owner = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->orderBy('id')->first() ?? User::orderBy('id')->firstOrFail();

        foreach (self::COURSES as $slug => $meta) {
            $dir = database_path("data/courses/{$slug}");
            $data = json_decode(File::get("{$dir}/course.json"), true);

            $course = Course::where('slug', $slug)->first();
            if (! $course) {
                // Hidden until reviewed: not published, completion not approved.
                $course = Course::create([
                    'slug' => $slug,
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'category' => $meta['category'],
                    'track' => 'quran',
                    'level' => 'beginner',
                    'is_published' => false,
                    'created_by' => $owner->id,
                ]);
            } else {
                $course->update(['title' => $data['title'], 'description' => $data['description']]);
            }

            // Cover (6 Dec 2026): set while the course has none or still has one
            // of ours ("courses/thumbnails/<slug>..."), so a cover the admin
            // uploads is never replaced. The version in the name makes browsers
            // fetch a redesigned cover instead of showing a cached one.
            $cover = "courses/thumbnails/{$slug}-" . self::COVER_VERSION . '.png';
            $ours = ! $course->thumbnail || str_starts_with($course->thumbnail, "courses/thumbnails/{$slug}");
            if ($ours && $course->thumbnail !== $cover && File::exists("{$dir}/cover.png")) {
                Storage::disk('public')->put($cover, File::get("{$dir}/cover.png"));
                if ($course->thumbnail) {
                    Storage::disk('public')->delete($course->thumbnail);
                }
                $course->forceFill(['thumbnail' => $cover])->save();
            }

            // A quiz belongs either to one lesson (lesson_id) or to the course
            // itself (course_id, the final test): both columns are unique.
            $quizIds = Quiz::where('course_id', $course->id)
                ->orWhereIn('lesson_id', $course->lessons()->pluck('id'))
                ->pluck('id');
            $attempted = QuizAttempt::whereIn('quiz_id', $quizIds)->exists();

            foreach ($data['lessons'] as $l) {
                $pdfPath = "lessons/quran-courses/{$slug}/{$l['pdf']}";
                Storage::disk('public')->put($pdfPath, File::get("{$dir}/{$l['pdf']}"));

                $lesson = Lesson::updateOrCreate(
                    ['course_id' => $course->id, 'order' => $l['order']],
                    ['title' => $l['title'], 'content' => $l['content'], 'file_path' => $pdfPath, 'file_name' => $l['pdf_name']]
                );

                if (! $attempted) {
                    $this->writeQuiz($course, $lesson->id, $l['quiz']);
                }
            }

            if (! $attempted) {
                $this->writeQuiz($course, null, $data['final_quiz']);
            }

            $this->command?->info("{$course->title}: " . count($data['lessons']) . ' lessons' . ($attempted ? ' (quizzes kept: already attempted)' : ''));
        }
    }

    private function writeQuiz(Course $course, ?int $lessonId, array $q): void
    {
        $quiz = $lessonId
            ? Quiz::updateOrCreate(['lesson_id' => $lessonId], ['course_id' => null, 'title' => $q['title'], 'passing_percentage' => $q['passing_percentage']])
            : Quiz::updateOrCreate(['course_id' => $course->id, 'lesson_id' => null], ['title' => $q['title'], 'passing_percentage' => $q['passing_percentage']]);
        $quiz->questions()->delete();
        foreach ($q['questions'] as $i => $question) {
            $quiz->questions()->create([
                'question' => $question['question'],
                'options' => $question['options'],
                'correct_option' => $question['correct'],
                'order' => $i + 1,
            ]);
        }
    }
}
