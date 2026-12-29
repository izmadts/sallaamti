<?php

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role;

// Owner, 29 Dec 2026: customer service (CR) edits a client's Nikah profile
// like the admin does, on the website and in the NC app.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    PermissionCatalog::ensureSeeded();
});

function editCsr(): User
{
    $role = Role::firstOrCreate(['name' => 'Csr', 'guard_name' => 'web']);
    $role->givePermissionTo('verification-fee.manage');
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->assignRole('matchmaker');
    $user->assignRole($role);

    return $user;
}

function editNc(): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->assignRole('matchmaker');

    return $user;
}

function editClientLead(User $counselor, bool $withProfile = true): Lead
{
    $profileId = null;
    if ($withProfile) {
        $member = User::factory()->create(['gender' => 'male']);
        $profileId = NikahProfile::withoutEvents(fn () => NikahProfile::create([
            'user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married',
            'guardian_name' => 'Test Guardian', 'guardian_contact' => '03009990001',
        ]))->id;
    }

    return Lead::create(['name' => 'Test Client', 'assigned_to' => $counselor->id, 'nikah_profile_id' => $profileId]);
}

test('a CR opens the edit form for any client profile on the website', function () {
    $lead = editClientLead(editNc());

    $this->actingAs(editCsr())->get(route('matchmaker.csr.profile.edit', $lead->nikah_profile_id))
        ->assertOk()
        ->assertSee(route('matchmaker.csr.profile.update', $lead->nikah_profile_id), false);
});

test('a CR saves through the admin save code; a plain counselor cannot', function () {
    $lead = editClientLead(editNc());

    // An empty form reaches validation (not 403): the same rules as the admin.
    $this->actingAs(editCsr())->putJson(route('matchmaker.csr.profile.update', $lead->nikah_profile_id), [])
        ->assertStatus(422)->assertJsonValidationErrors('city');

    $this->actingAs(editNc())->get(route('matchmaker.csr.profile.edit', $lead->nikah_profile_id))->assertForbidden();
    $this->actingAs(editNc())->putJson(route('matchmaker.csr.profile.update', $lead->nikah_profile_id), [])->assertForbidden();
});

test('the CR panel shows the edit button', function () {
    $lead = editClientLead(editNc());

    $this->actingAs(editCsr())->get(route('matchmaker.nikah.show', $lead->nikah_profile_id))
        ->assertOk()
        ->assertSee(route('matchmaker.csr.profile.edit', $lead->nikah_profile_id), false);
});

test('in the NC app a CR edits another counselor\'s client profile', function () {
    $lead = editClientLead(editNc());

    $this->actingAs(editCsr(), 'sanctum')->getJson("/api/v1/matchmaker/clients/{$lead->id}/profile")
        ->assertOk()->assertJsonPath('has_profile', true);

    $this->actingAs(editCsr(), 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile", ['profession' => 'Engineer'])
        ->assertOk();
    expect(NikahProfile::find($lead->nikah_profile_id)->profession)->toBe('Engineer');

    // A plain counselor still cannot touch another counselor's client.
    $this->actingAs(editNc(), 'sanctum')->getJson("/api/v1/matchmaker/clients/{$lead->id}/profile")->assertForbidden();
});

test('a CR cannot make a profile on another counselor\'s lead', function () {
    $lead = editClientLead(editNc(), withProfile: false);

    $this->actingAs(editCsr(), 'sanctum')->getJson("/api/v1/matchmaker/clients/{$lead->id}/profile")->assertForbidden();
});
