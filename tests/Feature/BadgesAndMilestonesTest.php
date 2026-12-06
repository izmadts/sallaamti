<?php

use App\Models\Course;
use App\Models\DuaRequest;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\BadgeAwarded;
use App\Services\Badges;
use App\Services\MemberJourney;
use App\Services\MemberSocial;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

// Levels plan, Phase 2: badges from the administration, antique donor badges,
// automatic Wall posts, and the admin's engagement numbers.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Notification::fake();
});

function adminUser(): User
{
    test()->seed(RoleSeeder::class);
    $a = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $a->assignRole('admin');

    return $a;
}

test('admin gives a badge: the member is told, it tops the profile, and the Wall congratulates', function () {
    $admin = adminUser();
    $m = User::factory()->create(['is_active' => true, 'gender' => 'male', 'name' => 'Hamza']);

    $this->actingAs($admin)->get('/admin/badges')->assertOk();
    $this->actingAs($admin)->post('/admin/badges', [
        'member' => $m->email, 'badge' => 'ustad', 'reason' => 'Teaches the Quran class every week', 'awarded_on' => '2026-12-06',
    ])->assertRedirect()->assertSessionHas('status');

    Notification::assertSentTo($m, BadgeAwarded::class);
    $p = MemberSocial::profile($m, User::factory()->create(), 'ur');
    expect($p['admin_badges'][0]['title'])->toBe('استاد')->and($p['admin_badges'][0]['reason'])->toBe('Teaches the Quran class every week');
    expect(DuaRequest::where('user_id', $m->id)->where('kind', 'milestone')->exists())->toBeTrue();
});

test('no automatic post when the member turned them off or the profile is not public', function () {
    $w = User::factory()->create(['is_active' => true, 'gender' => 'female']); // followers only by default
    $m = User::factory()->create(['is_active' => true, 'gender' => 'male', 'share_milestones' => false]);
    Badges::milestone($w, 'x');
    Badges::milestone($m, 'y');
    expect(DuaRequest::where('kind', 'milestone')->count())->toBe(0);
});

test('finishing a course posts on the Wall, and the post earns no stars', function () {
    $m = User::factory()->create(['is_active' => true, 'gender' => 'male', 'name' => 'Zaid']);
    $course = Course::create(['title' => 'توحید · Tawheed', 'slug' => 't-' . uniqid(), 'is_published' => true, 'created_by' => $m->id]);
    $e = Enrollment::create(['user_id' => $m->id, 'course_id' => $course->id]);
    $e->update(['completed_at' => now()]);

    expect(DuaRequest::where('kind', 'milestone')->value('body'))->toBe("Zaid نے «توحید» کورس مکمل کیا۔ ماشاءاللہ!
Zaid finished the course «Tawheed». MashaAllah!");
    expect(collect(MemberJourney::for($m, 'ur')['stars_breakdown'])->firstWhere('key', 'wall_duas'))->toBeNull();
});

test('every fifth level is announced once, old levels never', function () {
    $m = User::factory()->create(['is_active' => true, 'gender' => 'male', 'name' => 'Saad']);
    Badges::announceLevel($m, 7);  // first look: remembered, not posted
    Badges::announceLevel($m, 9);
    Badges::announceLevel($m, 10);
    Badges::announceLevel($m, 10);
    expect(DuaRequest::where('kind', 'milestone')->pluck('body')->all())->toBe(["Saad لیول 10 پر پہنچ گئے۔ ماشاءاللہ!
Saad reached Level 10. MashaAllah!"]);
});

test('antique badges come only from donations after Level 100, and never show the amount', function () {
    $m = User::factory()->create(['is_active' => true, 'gender' => 'male']);
    // Level 100 needs 51,450 stars: about Rs 25.7 lakh from donations alone (plus a few
    // membership stars). Rs 30 lakh leaves a bit over Rs 2.5 lakh after Level 100.
    DB::table('donations')->insert(['user_id' => $m->id, 'amount' => 3000000, 'payment_status' => 'confirmed', 'donor_name' => 'x', 'donation_number' => 'D-1', 'created_at' => now(), 'updated_at' => now()]);
    expect(MemberJourney::for($m, 'ur')['level']['number'])->toBe(100);

    Badges::checkDonor($m);
    $b = Badges::forUser($m);
    expect(collect($b['donor'])->pluck('code')->all())->toBe(['dirham'])
        ->and($b['donor'][0])->not->toHaveKey('reason');
    Notification::assertSentTo($m, BadgeAwarded::class, fn ($n) => ! str_contains($n->toArray($m)['message'], '000'));

    // Hidden on the profile until the member chooses to show them.
    expect(MemberSocial::profile($m, User::factory()->create(), 'ur')['donor_badges'])->toBe([]);
});

test('the admin engagement page works', function () {
    $admin = adminUser();
    $this->actingAs($admin)->get('/admin/engagement')->assertOk()->assertSee('Active today');
});
