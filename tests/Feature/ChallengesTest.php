<?php

use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Challenge::$forceUrdu = false; // static: reset between tests
});

function makeChallenge(array $o = []): Challenge
{
    return Challenge::create(array_merge([
        'slug' => 'c-' . uniqid(), 'title' => 'Test Challenge', 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-31',
        'target_days' => 3, 'window_type' => 'fajr', 'is_worship' => true, 'is_published' => true,
    ], $o));
}

function at(string $pk): void
{
    Carbon::setTestNow(Carbon::parse($pk, 'Asia/Karachi'));
}

afterEach(fn () => Carbon::setTestNow());

test('list only shows published live challenges', function () {
    at('2026-12-02 10:00');
    makeChallenge(['title' => 'Live One']);
    makeChallenge(['title' => 'Draft', 'is_published' => false]);
    makeChallenge(['title' => 'Over', 'ends_on' => '2026-11-30']);

    $titles = collect($this->getJson(route('api.v1.challenges.index'))->assertOk()->json('items'))->pluck('title');
    expect($titles)->toContain('Live One')->not->toContain('Draft')->not->toContain('Over');
});

test('join needs auth and happens once', function () {
    at('2026-12-02 10:00');
    $c = makeChallenge();
    $this->postJson(route('api.v1.challenges.join', $c))->assertUnauthorized();

    $u = User::factory()->create(['is_active' => true]);
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.join', $c))->assertOk()->assertJsonPath('item.me.joined', true);
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.join', $c))->assertOk();
    expect(ChallengeParticipant::count())->toBe(1);
});

test('fajr check-in only inside the window and once a day; streak and completion', function () {
    $c = makeChallenge();
    $u = User::factory()->create(['is_active' => true]);
    at('2026-12-02 10:00');
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.join', $c))->assertOk();

    // outside window
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.checkin', $c))->assertStatus(422)->assertJsonPath('reason', 'window_closed');

    at('2026-12-03 06:10');
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.checkin', $c))->assertOk()->assertJsonPath('item.me.days_done', 1);
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.checkin', $c))->assertStatus(422)->assertJsonPath('reason', 'already');

    at('2026-12-04 05:00');
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.checkin', $c))->assertOk()->assertJsonPath('item.me.current_streak', 2);

    // missed 5 Dec, back on 6 Dec: streak restarts, days keep adding, target 3 reached
    at('2026-12-06 05:00');
    $r = $this->actingAs($u, 'sanctum')->postJson(route('api.v1.challenges.checkin', $c))->assertOk();
    $r->assertJsonPath('item.me.current_streak', 1)->assertJsonPath('item.me.days_done', 3)->assertJsonPath('item.me.completed', true);
});

test('detail never exposes other members, only totals', function () {
    at('2026-12-03 06:00');
    $c = makeChallenge();
    $a = User::factory()->create(['is_active' => true]);
    $this->actingAs($a, 'sanctum')->postJson(route('api.v1.challenges.join', $c));
    $this->actingAs($a, 'sanctum')->postJson(route('api.v1.challenges.checkin', $c));

    $b = User::factory()->create(['is_active' => true]);
    $json = $this->actingAs($b, 'sanctum')->getJson(route('api.v1.challenges.show', $c))->assertOk()->json('item');
    expect($json['counters'])->toMatchArray(['joined' => 1, 'today' => 1]);
    expect($json['me']['joined'])->toBeFalse();
    expect(json_encode($json))->not->toContain($a->email ?? 'x@x')->not->toContain((string) $a->name);
});

test('draft challenge 404s on api and web', function () {
    $c = makeChallenge(['is_published' => false]);
    $this->getJson(route('api.v1.challenges.show', $c))->assertNotFound();
    $this->get(route('challenges.show', $c))->assertNotFound();
});

test('web page renders and web check-in works', function () {
    at('2026-12-03 06:00');
    $c = makeChallenge(['title' => 'Web Fajr']);
    $this->get(route('challenges.show', $c))->assertOk()->assertSee('Web Fajr');
    $this->get(route('challenges.index'))->assertOk()->assertSee('Web Fajr');

    $u = User::factory()->create(['is_active' => true]);
    $this->actingAs($u)->post(route('challenges.join', $c))->assertRedirect(route('challenges.show', $c));
    $this->actingAs($u)->post(route('challenges.checkin', $c))->assertRedirect(route('challenges.show', $c));
    expect(ChallengeParticipant::first()->days_done)->toBe(1);
});

test('the app gets challenge text in its own language; the website page stays Urdu', function () {
    $this->seed(\Database\Seeders\LanguageSeeder::class);
    \Illuminate\Support\Facades\Cache::forget('default_language');
    at('2026-12-02 10:00');
    $c = makeChallenge([
        'title' => 'رجال الفجر', 'title_en' => 'Rijal al-Fajr',
        'description' => 'اردو تفصیل', 'description_en' => 'English description',
        'checkin_label' => 'الحمدللہ', 'checkin_label_en' => 'Alhamdulillah, done',
    ]);

    $this->getJson("/api/v1/challenges/{$c->slug}", ['X-Locale' => 'en'])
        ->assertOk()
        ->assertJsonPath('item.title', 'Rijal al-Fajr')
        ->assertJsonPath('item.description', 'English description')
        ->assertJsonPath('item.checkin_label', 'Alhamdulillah, done')
        ->assertJsonPath('item.window.label_ur', '4:30 to 8:00 in the morning');

    $this->getJson("/api/v1/challenges/{$c->slug}", ['X-Locale' => 'ur'])
        ->assertJsonPath('item.title', 'رجال الفجر')
        ->assertJsonPath('item.description', 'اردو تفصیل');

    $this->get("/c/{$c->slug}")->assertOk()->assertSee('رجال الفجر');
    Challenge::$forceUrdu = false;
});

test('rules show in both languages with the whatsapp group and follow icons', function () {
    at('2026-12-02 10:00');
    \App\Models\Setting::set('challenge_whatsapp_group', 'https://chat.whatsapp.com/testgroup', 'social');
    // Real rule text: "م" holds the byte 0x85, which once split letters apart.
    $c = makeChallenge(['rules' => "فجر کی نماز مسجد میں باجماعت پڑھیں۔\r\nدوسرا اصول", 'rules_en' => "First rule\n\nSecond rule"]);

    $this->getJson(route('api.v1.challenges.show', $c))->assertOk()
        ->assertJsonPath('item.rules_ur', ['فجر کی نماز مسجد میں باجماعت پڑھیں۔', 'دوسرا اصول'])
        ->assertJsonPath('item.rules_en', ['First rule', 'Second rule'])
        ->assertJsonPath('item.whatsapp_group_url', 'https://chat.whatsapp.com/testgroup')
        ->assertJsonPath('item.social.whatsapp_channel', 'https://whatsapp.com/channel/0029Vakde1SFcowDP3r6C20f');

    $this->get(route('challenges.show', $c))->assertOk()
        ->assertSee('چیلنج کے اصول')->assertSee('Challenge rules')->assertSee('Second rule')
        ->assertSee('https://chat.whatsapp.com/testgroup');
});

// Owner (7 Dec 2026): a missed day must stay missed; the next day's tick
// must not look like it filled the missed day too.
test('a missed day stays missed and the calendar shows each real date', function () {
    $this->seed(\Database\Seeders\RijalAlFajrChallengeSeeder::class);
    $c = \App\Models\Challenge::where('slug', 'rijal-al-fajr')->first();
    $u = \App\Models\User::factory()->create(['is_active' => true]);
    $p = \App\Models\ChallengeParticipant::create(['challenge_id' => $c->id, 'user_id' => $u->id, 'joined_at' => \Illuminate\Support\Carbon::parse('2026-12-02 05:00', 'Asia/Karachi')]);
    foreach (['2026-12-02', '2026-12-03', '2026-12-05'] as $d) {
        [$ok] = $p->fresh()->checkIn(\Illuminate\Support\Carbon::parse("$d 05:30", 'Asia/Karachi'));
        expect($ok)->toBeTrue();
    }
    $p = $p->fresh();
    expect($p->days_done)->toBe(3)
        ->and(\App\Models\ChallengeCheckin::where('challenge_participant_id', $p->id)->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all())
        ->toBe(['2026-12-02', '2026-12-03', '2026-12-05']);

    $cal = collect($p->calendar(\Illuminate\Support\Carbon::parse('2026-12-06 09:00', 'Asia/Karachi')))->pluck('state', 'date')->all();
    expect($cal)->toBe(['2026-12-02' => 'done', '2026-12-03' => 'done', '2026-12-04' => 'missed', '2026-12-05' => 'done', '2026-12-06' => 'today']);
});
