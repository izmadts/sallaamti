<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Services\MemberJourney;
use App\Services\Referrals;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\DB;

// Referral and share stars (levels plan, owner decisions 13-14, 5 Dec 2026).

beforeEach(fn () => $this->seed(SettingsSeeder::class));

function stars(User $u, string $key): int
{
    return (int) (collect(MemberJourney::for($u->fresh(), 'ur')['stars_breakdown'])->firstWhere('key', $key)['stars'] ?? 0);
}

test('a friend who joins through the link gives 10, then 20 after a first lesson, and gets 10 welcome stars', function () {
    $me = User::factory()->create(['is_active' => true]);
    $code = Referrals::codeFor($me);

    $this->get('/r/' . $code)->assertRedirect();
    $this->get('/register?ref=' . $code)->assertCookie(Referrals::COOKIE);

    $friend = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    Referrals::attach($friend, $code);
    expect($friend->fresh()->referred_by)->toBe($me->id)
        ->and(stars($me, 'referrals'))->toBe(10)
        ->and(stars($friend, 'welcome'))->toBe(10);

    $course = Course::create(['title' => 'C', 'slug' => 'c-' . uniqid(), 'is_published' => true, 'created_by' => $me->id]);
    $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'L', 'content' => 'x', 'order' => 1]);
    LessonProgress::create(['user_id' => $friend->id, 'lesson_id' => $lesson->id, 'completed_at' => now()]);
    expect(stars($me, 'referrals'))->toBe(30);
});

test('only 10 friends a month count, and a second account on my own phone never counts', function () {
    $me = User::factory()->create(['is_active' => true, 'phone' => '+92 300 1234567']);
    $code = Referrals::codeFor($me);
    expect(Referrals::attach(User::factory()->create(['phone' => '03001234567']), $code))->toBeFalse();

    foreach (range(1, 12) as $i) {
        Referrals::attach(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]), $code);
    }
    expect(stars($me, 'referrals'))->toBe(100);
});

test('each new person opening a shared link gives 1 star, at most 5 a day; the app share link carries the code', function () {
    $me = User::factory()->create(['is_active' => true]);
    $code = Referrals::codeFor($me);
    foreach (range(1, 7) as $i) {
        Referrals::recordOpen($me, "visitor-$i", null);
    }
    Referrals::recordOpen($me, 'visitor-1', null); // the same person again
    Referrals::recordOpen($me, 'me', $me->id);     // my own open
    expect(DB::table('share_opens')->count())->toBe(7)->and(stars($me, 'shares'))->toBe(5);

    $post = \App\Models\DuaRequest::create(['user_id' => $me->id, 'body' => 'x', 'status' => 'approved']);
    $this->actingAs($me, 'sanctum')->getJson('/api/v1/wall')->assertOk()
        ->assertJsonFragment(['share_url' => route('wall.dua.show', $post) . '?ref=' . $code]);
});

test('an app member can add a friend\'s invite code in the first week', function () {
    $friend = User::factory()->create(['is_active' => true]);
    $me = User::factory()->create(['is_active' => true]);
    $this->actingAs($me, 'sanctum')->postJson('/api/v1/journey/referrer', ['code' => Referrals::codeFor($friend)])->assertOk();
    expect($me->fresh()->referred_by)->toBe($friend->id);
    $this->actingAs($me, 'sanctum')->postJson('/api/v1/journey/referrer', ['code' => 'ZZZZZZ'])->assertStatus(422);
});
