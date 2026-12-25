<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\NikahProfile;
use App\Models\User;
use App\Support\NikahScore;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

// Owner, 25 Dec 2026 ("Score OK"): Nikah Browse is ordered by the Sallaamti Score;
// Quran courses (completed, and partly done by %) lift a profile and show on its card.
class NikahScoreTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    private function makeUser(string $gender): User
    {
        self::$seq++;
        $user = User::create(['name' => 'Score User '.self::$seq, 'email' => 'score-'.self::$seq.'@example.test', 'password' => Hash::make('password')]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now(), 'gender' => $gender])->save();

        return $user;
    }

    private function makeProfile(string $gender): NikahProfile
    {
        $profile = NikahProfile::create(['user_id' => $this->makeUser($gender)->id, 'age' => 28, 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);
        $profile->forceFill(['is_active' => true, 'verification_status' => 'verified', 'payment_status' => 'confirmed', 'visibility' => 'public', 'last_active_at' => now()->subDays(40)])->save();

        return $profile->fresh();
    }

    private function quranCourse(string $title, int $lessons = 4): Course
    {
        $c = Course::create(['title' => $title, 'slug' => Str::slug($title).'-'.self::$seq++, 'track' => 'quran', 'category' => 'Quran Adab', 'is_published' => true, 'created_by' => $this->makeUser('male')->id]);
        for ($i = 1; $i <= $lessons; $i++) {
            Lesson::create(['course_id' => $c->id, 'title' => 'L'.$i, 'order' => $i]);
        }

        return $c;
    }

    public function test_quran_points_keep_rising_and_never_pass_the_cap(): void
    {
        $this->assertSame(0.0, NikahScore::quranPoints(0));
        $this->assertTrue(NikahScore::quranPoints(2) > NikahScore::quranPoints(1));
        $this->assertTrue(NikahScore::quranPoints(10) > NikahScore::quranPoints(9));
        $this->assertTrue(NikahScore::quranPoints(50) <= NikahScore::QURAN);
    }

    public function test_completed_and_partly_done_courses_lift_a_profile_in_browse(): void
    {
        $viewer = $this->makeProfile('male');
        $plain = $this->makeProfile('female');
        $learner = $this->makeProfile('female');
        $half = $this->makeProfile('female');

        $adab = $this->quranCourse('آدابِ قرآن · Etiquette of the Quran');
        $tawheed = $this->quranCourse('توحید · Tawheed');
        Enrollment::create(['user_id' => $learner->user_id, 'course_id' => $adab->id, 'completed_at' => now()]);
        Enrollment::create(['user_id' => $learner->user_id, 'course_id' => $tawheed->id, 'completed_at' => now()]);
        // Gaps (2 courses = 7.2, 75% of one = 3.1, none = 0) are wider than the daily shuffle (1.5).
        foreach ($adab->lessons()->take(3)->get() as $lesson) {
            LessonProgress::create(['user_id' => $half->user_id, 'lesson_id' => $lesson->id, 'completed_at' => now()]);
        }

        $res = $this->actingAs($viewer->user)->getJson('/api/v1/nikah/browse')->assertOk();
        $ids = collect($res->json('profiles'))->pluck('id')->all();
        $this->assertSame([$learner->id, $half->id, $plain->id], $ids);

        $first = $res->json('profiles.0');
        $this->assertSame(['Etiquette of the Quran', 'Tawheed'], $first['quran_courses_done']);
        $second = $res->json('profiles.1');
        $this->assertSame(75, $second['quran_courses_progress'][0]['percent']);
        $this->assertNotNull($res->json('my_score.score'));
    }

    public function test_my_score_lists_next_courses_and_tips(): void
    {
        $me = $this->makeProfile('male');
        $this->quranCourse('توحید · Tawheed');

        $res = $this->actingAs($me->user)->getJson('/api/v1/nikah/my-score')->assertOk();
        $this->assertSame('Tawheed', $res->json('next_courses.0.title'));
        $this->assertNotEmpty($res->json('tips'));
        $this->assertSame(50, $res->json('max'));
    }

    public function test_web_browse_shows_the_score_box_and_course_badge(): void
    {
        $viewer = $this->makeProfile('male');
        $learner = $this->makeProfile('female');
        $c = $this->quranCourse('توحید · Tawheed');
        Enrollment::create(['user_id' => $learner->user_id, 'course_id' => $c->id, 'completed_at' => now()]);

        $this->actingAs($viewer->user)->get(route('nikah.browse'))
            ->assertOk()
            ->assertSee('Your Sallaamti Score')
            ->assertSee('✓ Tawheed', false);
    }
}
