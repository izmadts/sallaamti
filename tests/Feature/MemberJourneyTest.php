<?php

use App\Models\Challenge;
use App\Models\User;
use App\Services\MemberJourney;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->seed(SettingsSeeder::class));
afterEach(fn () => Carbon::setTestNow());

test('level thresholds', function () {
    expect(MemberJourney::levelFor(0)['number'])->toBe(1);
    expect(MemberJourney::levelFor(49)['to_next'])->toBe(1);
    expect(MemberJourney::levelFor(500)['name_ur'])->toBe('مددگار');
    expect(MemberJourney::levelFor(99999)['number'])->toBe(10);
    expect(MemberJourney::levelFor(99999)['next_min'])->toBeNull();
});

test('journey api needs auth, records attendance once a day and returns level', function () {
    $this->getJson(route('api.v1.journey.show'))->assertUnauthorized();
    Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'Asia/Karachi'));
    $u = User::factory()->create(['is_active' => true, 'created_at' => now()->subDays(40)]);

    $r = $this->actingAs($u, 'sanctum')->getJson(route('api.v1.journey.show'))->assertOk();
    $this->actingAs($u, 'sanctum')->getJson(route('api.v1.journey.show'))->assertOk();
    expect(DB::table('member_attendance_days')->where('user_id', $u->id)->count())->toBe(1);

    // 1 attendance star + 10 for the 30-day membership anniversary
    $r->assertJsonPath('journey.stars', 11)->assertJsonPath('journey.level.number', 1)->assertJsonPath('journey.attendance.today', true);
    expect(collect($r->json('journey.badges'))->firstWhere('code', 'member_30')['earned'])->toBeTrue();
});

test('attendance streak and full weeks', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-13 09:00', 'Asia/Karachi')); // Sunday
    $u = User::factory()->create(['is_active' => true]);
    foreach (range(7, 13) as $d) {
        DB::table('member_attendance_days')->insert(['user_id' => $u->id, 'day' => "2026-12-" . str_pad($d, 2, '0', STR_PAD_LEFT), 'source' => 'app']);
    }
    $j = MemberJourney::for($u);
    expect($j['attendance']['streak'])->toBe(7);
    expect(collect($j['stars_breakdown'])->firstWhere('key', 'streak_weeks')['stars'])->toBe(5);
});

test('worship challenge completion gives a private badge and no stars', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'Asia/Karachi'));
    $u = User::factory()->create(['is_active' => true]);
    $c = Challenge::create(['slug' => 'rijal-al-fajr', 'title' => 'Fajr', 'starts_on' => '2026-12-01', 'target_days' => 40, 'window_type' => 'fajr', 'is_worship' => true, 'is_published' => true]);
    $c->participants()->create(['user_id' => $u->id, 'joined_at' => now(), 'days_done' => 40, 'completed_at' => now()]);

    $j = MemberJourney::for($u);
    $badge = collect($j['badges'])->firstWhere('code', 'challenge_rijal-al-fajr');
    expect($badge['earned'])->toBeTrue()->and($badge['private'])->toBeTrue();
    expect(collect($j['stars_breakdown'])->firstWhere('key', 'challenges'))->toBeNull();
});

test('my-journey web page renders for a member', function () {
    $u = User::factory()->create(['is_active' => true]);
    $this->actingAs($u)->get(route('journey.show'))->assertOk()->assertSee('سلامتی کا سفر');
});

test('member dashboard shows the journey card', function () {
    $u = User::factory()->create(['is_active' => true]);
    $this->actingAs($u)->get('/dashboard')->assertOk()->assertSee('سلامتی کا سفر');
});

test('journey text follows the app language; the website journey stays Urdu', function () {
    $this->seed(\Database\Seeders\LanguageSeeder::class);
    \Illuminate\Support\Facades\Cache::forget('default_language');
    $user = \App\Models\User::factory()->create(['is_active' => true]);

    $en = $this->actingAs($user, 'sanctum')->getJson('/api/v1/journey', ['X-Locale' => 'en'])->assertOk()->json('journey');
    expect($en['level']['name_ur'])->toBe('New traveller');
    expect(collect($en['modules'])->pluck('label_ur'))->toContain('Quran courses');
    expect($en['note_ur'])->toStartWith('Your level');

    $ur = $this->actingAs($user, 'sanctum')->getJson('/api/v1/journey', ['X-Locale' => 'ur'])->json('journey');
    expect($ur['level']['name_ur'])->toBe('نیا مسافر');

    expect(\App\Services\MemberJourney::for($user, 'ur')['level']['name_ur'])->toBe('نیا مسافر');
});
