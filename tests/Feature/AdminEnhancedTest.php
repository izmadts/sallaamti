<?php

use App\Models\Course;
use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\Question;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role;

// Owner audit, 25 Dec 2026: admin panel enhanced (branch claude/admin-enhanced).

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    PermissionCatalog::ensureSeeded();
});

function aeAdmin(): User
{
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $u->assignRole('admin');

    return $u;
}

function aeCsr(): User
{
    $role = Role::firstOrCreate(['name' => 'Csr', 'guard_name' => 'web']);
    $role->givePermissionTo('verification-fee.manage');
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $u->assignRole('matchmaker');
    $u->assignRole($role);

    return $u;
}

function aeNc(): User
{
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $u->assignRole('matchmaker');

    return $u;
}

function aeProfile(array $attrs = []): NikahProfile
{
    $member = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'gender' => 'female', 'phone' => '03001234567']);

    return NikahProfile::create(array_merge(['user_id' => $member->id, 'age' => 25, 'city' => 'Multan'], $attrs));
}

test('every new nikah profile gets a share token', function () {
    expect(aeProfile()->public_token)->toHaveLength(32);
});

test('customer service sees the full phone, a plain counselor sees it masked', function () {
    $lead = Lead::create(['name' => 'Client', 'phone' => '03451234567']);

    $this->actingAs(aeCsr());
    expect(\App\Support\LeadGuard::phoneForViewer($lead))->toBe('03451234567');

    $this->actingAs(aeNc());
    expect(\App\Support\LeadGuard::phoneForViewer($lead))->not->toBe('03451234567');
});

// Owner, 29 Dec 2026: customer service (CR) checks; the admin gives the final verify.
test('customer service checks a profile from the matchmaker desk, a counselor cannot, and only the admin verifies', function () {
    $profile = aeProfile(['payment_status' => 'submitted', 'verification_status' => 'pending']);

    $this->actingAs(aeNc())->post(route('matchmaker.csr.approve', $profile))->assertForbidden();

    $csr = aeCsr();
    $this->actingAs($csr)->get(route('matchmaker.csr.queue'))->assertOk()->assertSee('#' . $profile->id);
    $this->actingAs($csr)->post(route('matchmaker.csr.approve', $profile))->assertRedirect()->assertSessionHas('status');
    $fresh = $profile->fresh();
    expect($fresh->verification_status)->toBe('pending')
        ->and($fresh->payment_status)->toBe('submitted')
        ->and($fresh->csr_check)->toBe('ok')
        ->and($fresh->csr_checked_by)->toBe($csr->id);

    $admin = aeAdmin();
    $this->actingAs($admin)->get(route('admin.nikah.payments'))->assertOk()->assertSee('CR checked');
    $this->actingAs($admin)->post(route('admin.nikah.payments.confirm-verify', $profile))->assertSessionHas('status');
    expect($profile->fresh()->payment_status)->toBe('confirmed')
        ->and($profile->fresh()->verification_status)->toBe('verified');
});

test('customer service notes a problem with a reason, which does not reject the profile', function () {
    $profile = aeProfile(['payment_status' => 'submitted', 'verification_status' => 'pending']);
    $csr = aeCsr();

    $this->actingAs($csr)->post(route('matchmaker.csr.reject', $profile), ['rejection_reason' => ''])->assertSessionHasErrors('rejection_reason');
    $this->actingAs($csr)->post(route('matchmaker.csr.reject', $profile), ['rejection_reason' => 'CNIC does not match'])->assertRedirect();
    expect($profile->fresh()->verification_status)->toBe('pending')
        ->and($profile->fresh()->csr_check)->toBe('problem')
        ->and($profile->fresh()->csr_check_note)->toBe('CNIC does not match');
});

test('an admin on the matchmaker desk still verifies and rejects for real', function () {
    $profile = aeProfile(['payment_status' => 'confirmed', 'verification_status' => 'pending']);
    $admin = aeAdmin();
    $admin->assignRole('matchmaker');

    $this->actingAs($admin)->post(route('matchmaker.csr.approve', $profile))->assertRedirect();
    expect($profile->fresh()->verification_status)->toBe('verified');
});

test('customer service may open the fee receipt but never the CNIC', function () {
    \Illuminate\Support\Facades\Storage::fake('private');
    \Illuminate\Support\Facades\Storage::disk('private')->put('pay/r.jpg', 'x');
    \Illuminate\Support\Facades\Storage::disk('private')->put('cnic/f.jpg', 'x');
    $profile = aeProfile(['payment_status' => 'submitted']);
    $profile->forceFill(['payment_screenshot' => 'pay/r.jpg', 'cnic_front_image' => 'cnic/f.jpg'])->save();

    $csr = aeCsr();
    $this->actingAs($csr)->get(route('nikah.file', [$profile, 'payment_screenshot']))->assertOk();
    $this->actingAs($csr)->get(route('nikah.file', [$profile, 'cnic_front_image']))->assertForbidden();
    $this->actingAs(aeNc())->get(route('nikah.file', [$profile, 'payment_screenshot']))->assertForbidden();
    $this->actingAs($csr, 'sanctum')->get("/api/v1/matchmaker/verify/{$profile->id}/receipt")->assertOk();
    $this->actingAs(aeNc(), 'sanctum')->get("/api/v1/matchmaker/verify/{$profile->id}/receipt")->assertForbidden();
});

test('a lead cannot be set to Verified by hand before its profile is verified', function () {
    $profile = aeProfile(['payment_status' => 'unpaid']);
    $lead = Lead::create(['name' => 'Client', 'phone' => '03001234567', 'status' => 'pending_payment', 'nikah_profile_id' => $profile->id]);

    expect(fn () => \App\Support\LeadGuard::checkProfileStatus($lead, 'verified'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('Go live publishes a course and opens its certificate in one step', function () {
    $admin = aeAdmin();
    $course = Course::create(['title' => 'Test course', 'slug' => 'test-course', 'created_by' => $admin->id, 'track' => 'quran', 'is_published' => false]);
    $course->lessons()->create(['title' => 'L1', 'content' => 'x', 'order' => 1]);

    $this->actingAs($admin)->post(route('admin.courses.go-live', $course))->assertRedirect();
    $course->refresh();
    expect($course->is_published)->toBeTrue()->and($course->completion_approved_at)->not->toBeNull();

    $this->actingAs($admin)->get(route('admin.courses.index'))->assertOk()->assertSee('Live');
});

test('Q&A refuses too short, linked, repeated and too many questions', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($u, 'sanctum');
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

    $this->postJson('/api/v1/questions', ['question' => 'hi'])->assertStatus(422);
    $this->postJson('/api/v1/questions', ['question' => 'Please see www.example.com for my question'])->assertStatus(422);

    $q = 'Kya roze mein miswak karna jaiz hai?';
    $this->postJson('/api/v1/questions', ['question' => $q])->assertCreated();
    $this->postJson('/api/v1/questions', ['question' => $q])->assertStatus(422);
    $this->postJson('/api/v1/questions', ['question' => 'Zakat kis maal par farz hoti hai?'])->assertCreated();
    $this->postJson('/api/v1/questions', ['question' => 'Witr ki namaz kitni rakat hai?'])->assertCreated();
    $this->postJson('/api/v1/questions', ['question' => 'Safar mein namaz qasr kaise karein?'])->assertStatus(422);
    expect(Question::where('user_id', $u->id)->count())->toBe(3);
});

test('admin search opens a single match directly and lists many', function () {
    $admin = aeAdmin();
    $lead = Lead::create(['name' => 'Unique Zubaida', 'phone' => '03219876543']);

    $this->actingAs($admin)->get(route('admin.search', ['q' => 'Unique Zubaida']))->assertRedirect(route('admin.leads.show', $lead));
    $this->actingAs($admin)->get(route('admin.search', ['q' => 'L' . $lead->id]))->assertRedirect(route('admin.leads.show', $lead));
    $this->actingAs($admin)->get(route('admin.search', ['q' => 'zz-no-match']))->assertOk()->assertSee('No leads found');
});

test('admin pages from the audit open without errors', function () {
    $admin = aeAdmin();
    $profile = aeProfile();
    $lead = Lead::create(['name' => 'Client', 'phone' => '03001234567', 'nikah_profile_id' => $profile->id]);

    foreach ([
        route('admin.dashboard'),
        route('admin.leads.index'),
        route('admin.leads.show', $lead),
        route('admin.nikah.profiles'),
        route('admin.nikah.show', $profile),
        route('admin.users.index'),
        route('admin.users.show', $profile->user_id),
        route('admin.courses.index'),
    ] as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
    $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('Aaj ka kaam');
});

test('teacher pages use the teacher desk', function () {
    $t = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $t->assignRole('teacher');

    $this->actingAs($t)->get(route('teacher.schedule'))->assertOk()->assertSee('My Groups');
});

test('the NC app verify queue works for customer service only', function () {
    $profile = aeProfile(['payment_status' => 'confirmed', 'verification_status' => 'pending']);

    $this->actingAs(aeNc(), 'sanctum')->getJson('/api/v1/matchmaker/verify-queue')->assertForbidden();

    $csr = aeCsr();
    $this->actingAs($csr, 'sanctum')->getJson('/api/v1/matchmaker/verify-queue')
        ->assertOk()->assertJsonPath('data.0.profile_id', $profile->id)->assertJsonPath('data.0.ready_to_verify', true)
        ->assertJsonPath('data.0.csr_check', null);
    $this->actingAs($csr, 'sanctum')->postJson("/api/v1/matchmaker/verify/{$profile->id}/approve")->assertOk()->assertJsonPath('csr_check', 'ok');
    expect($profile->fresh()->verification_status)->toBe('pending')->and($profile->fresh()->csr_check)->toBe('ok');
    $this->actingAs($csr, 'sanctum')->getJson('/api/v1/auth/me')->assertJsonPath('user.is_csr', true);
});

test('staff with edit rights can open the list, and their menu shows only their areas', function () {
    $role = Role::firstOrCreate(['name' => 'Posts staff', 'guard_name' => 'web']);
    $role->syncPermissions(['community-posts.manage', 'donations.view']);
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $staff->assignRole($role);

    $this->actingAs($staff)->get(route('admin.community-posts.index'))->assertOk();
    $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()
        ->assertSee(route('admin.community-posts.index'), false)
        ->assertSee(route('admin.donations.index'), false)
        ->assertDontSee(route('admin.questions.index'), false)
        ->assertDontSee('All numbers');
});

test('a lead shows the profile with the same phone and links it in one tap', function () {
    $admin = aeAdmin();
    $profile = \App\Models\NikahProfile::withoutEvents(fn () => aeProfile()); // member phone 03001234567, made before own-profile leads
    $lead = Lead::create(['name' => 'Walk-in', 'phone' => '+92 300 1234567']);

    $found = \App\Support\ProfileSuggestions::forLead($lead);
    expect($found)->toHaveCount(1)->and($found->first()['profile']->id)->toBe($profile->id)->and($found->first()['why'])->toBe('Same phone');

    $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Link this profile')->assertSee('#' . $profile->id);
    $this->actingAs($admin)->post(route('admin.leads.link-profile', $lead), ['nikah_profile_id' => $profile->id])->assertRedirect();
    expect($lead->fresh()->nikah_profile_id)->toBe($profile->id);
    expect(\App\Support\ProfileSuggestions::forLead($lead->fresh()))->toBeEmpty();
});
