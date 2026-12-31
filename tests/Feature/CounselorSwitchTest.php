<?php

use App\Models\CommissionLedgerEntry;
use App\Models\CommissionRule;
use App\Models\CounselorChangeRequest;
use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use App\Support\CounselorSwitch;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// Owner, 25 Dec 2026: a lead the office gave a counselor moves to another
// counselor only with the admin's OK; the verification commission goes to that
// office counselor whoever uploads the receipt; a member who registers with an
// office lead's phone is joined to that lead (no second lead).

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    PermissionCatalog::ensureSeeded();
    CommissionRule::ensureSeeded();
    Storage::fake('private');
    Notification::fake();
});

function switchUser(string $role): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->assignRole($role);

    return $user;
}

// The office (admin) makes a lead and gives it to $nc; the client then
// registers in the member app with the same phone.
function officeLeadAndMember(User $admin, User $nc): array
{
    test()->actingAs($admin);
    $lead = Lead::create(['name' => 'Client', 'phone' => '03451234567', 'source' => 'facebook', 'status' => 'new', 'created_by' => $admin->id]);
    $lead->update(['assigned_to' => $nc->id]);

    $member = User::factory()->create(['phone' => '03451234567', 'gender' => 'male', 'is_active' => true, 'email_verified_at' => now()]);
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);
    $profile->forceFill(['verification_status' => 'pending', 'payment_status' => 'unpaid'])->save();

    return [$lead->fresh(), $member->fresh(), $profile];
}

test('a member registering with an office lead phone is joined to that lead, no second lead', function () {
    $admin = switchUser('admin');
    $nc1 = switchUser('matchmaker');
    [$lead, , $profile] = officeLeadAndMember($admin, $nc1);

    expect($lead->nikah_profile_id)->toBe($profile->id)
        ->and(Lead::count())->toBe(1)
        ->and(CounselorSwitch::officeCounselorId($lead))->toBe($nc1->id);
});

test('switching away from the office counselor waits for the admin, in the app and on the website', function () {
    $admin = switchUser('admin');
    $nc1 = switchUser('matchmaker');
    $nc2 = switchUser('matchmaker');
    [$lead, $member] = officeLeadAndMember($admin, $nc1);

    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $nc2->id])
        ->assertStatus(422)->assertJsonValidationErrors('counselor_id');
    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/release-counselor')->assertStatus(422);

    expect($lead->fresh()->assigned_to)->toBe($nc1->id)
        ->and(Lead::count())->toBe(1)
        ->and(CounselorChangeRequest::pending()->count())->toBe(1);

    // the latest ask replaces the earlier one
    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $nc2->id])->assertStatus(422);
    $req = CounselorChangeRequest::pending()->first();
    expect($req->to_counselor_id)->toBe($nc2->id)->and(CounselorChangeRequest::pending()->count())->toBe(1);

    $this->actingAs($member, 'sanctum')->getJson('/api/v1/nikah/my-lead')
        ->assertOk()->assertJsonPath('lead.counselor.id', $nc1->id)->assertJsonPath('lead.counselor_change_request.state', 'pending');

    // website: same rule
    $this->actingAs($member)->post(route('nikah.hire-counselor', [], false), ['counselor_id' => $nc2->id])->assertSessionHasErrors('counselor_id');
    expect($lead->fresh()->assigned_to)->toBe($nc1->id);

    // the admin approves: the lead moves, and the new counselor is the office counselor now
    $this->actingAs($admin)->get(route('admin.leads.counselor-changes.index'))->assertOk()->assertSee($nc2->name);
    $this->actingAs($admin)->post(route('admin.leads.counselor-changes.approve', $req))->assertRedirect();
    expect($lead->fresh()->assigned_to)->toBe($nc2->id)
        ->and($req->fresh()->state)->toBe('approved')
        ->and(CounselorSwitch::officeCounselorId($lead->fresh()))->toBe($nc2->id);
});

test('the admin can reject with a note; going back to the office counselor needs nobody', function () {
    $admin = switchUser('admin');
    $nc1 = switchUser('matchmaker');
    $nc2 = switchUser('matchmaker');
    [$lead, $member] = officeLeadAndMember($admin, $nc1);

    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $nc2->id])->assertStatus(422);
    $req = CounselorChangeRequest::first();
    $this->actingAs($admin)->post(route('admin.leads.counselor-changes.reject', $req), [])->assertSessionHasErrors('review_note');
    $this->actingAs($admin)->post(route('admin.leads.counselor-changes.reject', $req), ['review_note' => 'NC1 is working on it'])->assertRedirect();
    expect($req->fresh()->state)->toBe('rejected')->and($lead->fresh()->assigned_to)->toBe($nc1->id);

    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $nc1->id])->assertCreated();
});

// Owner, 31 Dec 2026: any counselor on the lead, even one the member picked, needs the admin to change.
test('a member who chose a counselor themselves needs the admin to switch to another', function () {
    $nc1 = switchUser('matchmaker');
    $nc2 = switchUser('matchmaker');
    $member = User::factory()->create(['phone' => '03009998877', 'is_active' => true, 'email_verified_at' => now()]);
    NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);
    $member = $member->fresh();

    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $nc1->id])->assertCreated();
    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $nc2->id])->assertStatus(422);

    expect(Lead::count())->toBe(1)->and(Lead::first()->assigned_to)->toBe($nc1->id)
        ->and(CounselorChangeRequest::pending()->count())->toBe(1)
        ->and(CounselorChangeRequest::first()->to_counselor_id)->toBe($nc2->id);

    // Self-service too goes to the admin.
    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/release-counselor')->assertStatus(422);
    expect(Lead::first()->assigned_to)->toBe($nc1->id);
});

test('the verification commission goes to the office counselor, whoever uploads the receipt', function () {
    $admin = switchUser('admin');
    $nc1 = switchUser('matchmaker');
    $nc2 = switchUser('matchmaker');
    [$lead, $member, $profile] = officeLeadAndMember($admin, $nc1);

    // the member's own switch (made before this rule) moved the lead to NC2, who uploads the receipt
    $this->actingAs($member);
    $lead->update(['assigned_to' => $nc2->id]);
    $this->actingAs($nc2, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [
        'payment_method' => 'jazzcash', 'payment_reference' => 'TID9', 'payment_screenshot' => UploadedFile::fake()->image('r.jpg', 300, 500),
    ])->assertOk();
    expect($profile->fresh()->payment_submitted_by)->toBe($nc2->id);

    $this->actingAs($admin)->post(route('admin.nikah.payments.confirm', $profile))->assertRedirect();

    $entry = CommissionLedgerEntry::where('source_id', $profile->id)->where('rule_type', 'verified_profile')->first();
    expect($entry)->not->toBeNull()->and($entry->matchmaker_id)->toBe($nc1->id);
});

test('the lead list links to the client profile and its manage page', function () {
    $admin = switchUser('admin');
    $nc1 = switchUser('matchmaker');
    [, , $profile] = officeLeadAndMember($admin, $nc1);

    $this->actingAs($admin)->get(route('admin.leads.index'))->assertOk()
        ->assertSee(route('admin.nikah.show', $profile), false)
        ->assertSee(route('admin.nikah.edit', $profile), false)
        ->assertSee('Manage profile');
});

test('leads:link-profiles joins profiles made before the rule', function () {
    $member = User::factory()->create(['phone' => '03111112222']);
    $profile = NikahProfile::withoutEvents(fn () => NikahProfile::create(['user_id' => $member->id, 'age' => 30, 'city' => 'Karachi', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']));
    $lead = Lead::create(['name' => 'Old', 'phone' => '03111112222', 'source' => 'facebook', 'status' => 'new']);

    $this->artisan('leads:link-profiles --dry-run')->assertSuccessful();
    expect($lead->fresh()->nikah_profile_id)->toBeNull();
    $this->artisan('leads:link-profiles')->assertSuccessful();
    expect($lead->fresh()->nikah_profile_id)->toBe($profile->id);
});

test('owner scenario: fee confirmed with NC1 stays NC1, then after an approved switch the package goes to NC2', function () {
    $admin = switchUser('admin');
    $nc1 = switchUser('matchmaker');
    $nc2 = switchUser('matchmaker');
    [$lead, $member, $profile] = officeLeadAndMember($admin, $nc1);

    // verification with NC1
    $this->actingAs($nc1, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [
        'payment_method' => 'jazzcash', 'payment_reference' => 'TID1', 'payment_screenshot' => UploadedFile::fake()->image('r.jpg', 300, 500),
    ])->assertOk();
    $this->actingAs($admin)->post(route('admin.nikah.payments.confirm', $profile))->assertRedirect();

    // the member moves to NC2 and the admin approves
    $this->actingAs($member, 'sanctum')->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $nc2->id])->assertStatus(422);
    $this->actingAs($admin)->post(route('admin.leads.counselor-changes.approve', CounselorChangeRequest::first()))->assertRedirect();

    // a package bought now earns NC2
    $package = \App\Models\NikahPackage::create(['name' => 'Gold', 'slug' => 'gold-switch', 'price' => 12000]);
    $lead->fresh()->forceFill(['pending_package_id' => $package->id, 'package_payment_status' => 'submitted', 'package_payment_method' => 'jazzcash'])->save();
    $this->actingAs($admin)->post(route('admin.leads.package-payment.confirm', $lead))->assertRedirect();

    $verified = CommissionLedgerEntry::where('rule_type', 'verified_profile')->get();
    $package = CommissionLedgerEntry::where('rule_type', 'package')->get();
    expect($verified)->toHaveCount(1)->and($verified->first()->matchmaker_id)->toBe($nc1->id)
        ->and($package)->toHaveCount(1)->and($package->first()->matchmaker_id)->toBe($nc2->id);
});

// 29 Dec 2026 log: my-lead gave a 500 ("Undefined variable $user") to every
// member without a lead, on each app open.
test('my-lead answers a member without any lead, and joins a profile-less lead with their email', function () {
    $member = User::factory()->create(['phone' => '03119998877', 'email' => 'nolead@example.test', 'gender' => 'female', 'is_active' => true, 'email_verified_at' => now()]);
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 25, 'city' => 'Multan', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);

    $member = $member->fresh();
    $r = $this->actingAs($member, 'sanctum')->getJson('/api/v1/nikah/my-lead');
    $r->assertOk()->assertJsonPath('lead', null);

    $nc = switchUser('matchmaker');
    $lead = Lead::create(['name' => 'Client', 'email' => 'NoLead@example.test', 'source' => 'facebook', 'status' => 'new', 'assigned_to' => $nc->id]);
    $this->actingAs($member, 'sanctum')->getJson('/api/v1/nikah/my-lead')->assertOk()->assertJsonPath('lead.counselor.id', $nc->id);
    expect($lead->fresh()->nikah_profile_id)->toBe($profile->id);
});
