<?php

use App\Models\Comment;
use App\Models\Course;
use App\Models\DuaRequest;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Reaction;
use App\Models\User;
use App\Services\DailyTasks;
use App\Services\MemberJourney;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Levels plan, part 2 (owner, 5 Dec 2026): daily tasks, a bonus when all are
// done, at most 20 stars a day, a streak of complete days with one forgiven
// miss a week.

beforeEach(fn () => $this->seed(SettingsSeeder::class));
afterEach(fn () => Carbon::setTestNow());

function doAllTasks(User $u, string $day): void
{
    foreach (array_keys(DailyTasks::TASKS) as $t) {
        DB::table('member_daily_tasks')->insert(['user_id' => $u->id, 'day' => $day, 'task' => $t, 'created_at' => now()]);
    }
}

test('tasks are marked when the member does them, and the read button works', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-06 10:00', 'Asia/Karachi'));
    $u = User::factory()->create(['is_active' => true]);
    $course = Course::create(['title' => 'C', 'slug' => 'c-'.uniqid(), 'is_published' => true, 'created_by' => $u->id]);
    $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'L', 'content' => 'x', 'order' => 1]);

    LessonProgress::create(['user_id' => $u->id, 'lesson_id' => $lesson->id, 'completed_at' => now()]);
    Comment::create(['commentable_type' => Lesson::class, 'commentable_id' => $lesson->id, 'user_id' => $u->id, 'body' => 'JazakAllah']);
    Reaction::create(['reactable_type' => Lesson::class, 'reactable_id' => $lesson->id, 'user_id' => $u->id, 'type' => 'mashaallah']); // not a Wall post
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.journey.tasks.read'))->assertOk()
        ->assertJsonPath('journey.daily.done_count', 3)
        ->assertJsonPath('journey.daily.stars_today', 2 + 5 + 2)
        ->assertJsonPath('journey.daily.all_done', false);

    $wallPost = DuaRequest::create(['user_id' => User::factory()->create()->id, 'kind' => 'general', 'body' => 'x', 'status' => 'approved']);
    Reaction::create(['reactable_type' => $wallPost->getMorphClass(), 'reactable_id' => $wallPost->id, 'user_id' => $u->id, 'type' => 'like']); // any reaction on a Wall post (26 Dec 2026)
    $daily = MemberJourney::for($u, 'ur')['daily'];
    expect($daily['all_done'])->toBeTrue()->and($daily['stars_today'])->toBe(2 + 5 + 2 + 1 + 5)->and($daily['streak'])->toBe(1);
    expect(collect(MemberJourney::for($u, 'ur')['stars_breakdown'])->firstWhere('key', 'daily_tasks')['stars'])->toBe(15);

    // Marking twice changes nothing.
    DailyTasks::mark($u->id, 'read');
    expect(DB::table('member_daily_tasks')->where('user_id', $u->id)->count())->toBe(4);
});

test('the website read button marks the task', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($u)->post(route('journey.tasks.read'))->assertRedirect();
    expect(DB::table('member_daily_tasks')->where('user_id', $u->id)->where('task', 'read')->exists())->toBeTrue();
});

test('streak counts complete days, forgives one miss a week, ends on the second', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-13 20:00', 'Asia/Karachi')); // Sunday
    $u = User::factory()->create(['is_active' => true]);
    // Week of 7-13 Dec: complete every day except Wednesday the 9th.
    foreach ([7, 8, 10, 11, 12, 13] as $d) {
        doAllTasks($u, sprintf('2026-12-%02d', $d));
    }
    // Week of 30 Nov - 6 Dec: complete 5 and 6 Dec.
    doAllTasks($u, '2026-12-05');
    doAllTasks($u, '2026-12-06');

    $s = DailyTasks::streak($u->id);
    expect($s['days'])->toBe(8)->and($s['save_used_this_week'])->toBeTrue();

    // Missing the 11th too: the 11th takes this week's save, so the 10th still
    // counts, and the 9th (a second miss in the same week) ends the streak.
    DB::table('member_daily_tasks')->where('user_id', $u->id)->where('day', '2026-12-11')->delete();
    expect(DailyTasks::streak($u->id)['days'])->toBe(3); // 13, 12 and 10
});

test('today not finished yet keeps yesterday\'s streak', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00', 'Asia/Karachi'));
    $u = User::factory()->create(['is_active' => true]);
    doAllTasks($u, '2026-12-08');
    doAllTasks($u, '2026-12-09');
    expect(DailyTasks::streak($u->id)['days'])->toBe(2);
});

test('the website dashboard shows today\'s tasks', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($u)->get('/dashboard')->assertOk()->assertSee("Today's tasks")->assertSee('+5 ⭐', false);
});

test('a Like on a Wall post marks the react task (one post type since 26 Dec 2026)', function () {
    $u = User::factory()->create(['is_active' => true]);
    $post = DuaRequest::create(['user_id' => User::factory()->create()->id, 'body' => 'x', 'status' => 'approved']);
    Reaction::create(['reactable_type' => $post->getMorphClass(), 'reactable_id' => $post->id, 'user_id' => $u->id, 'type' => 'like']);
    expect(DB::table('member_daily_tasks')->where('user_id', $u->id)->where('task', 'ameen')->exists())->toBeTrue();
});
