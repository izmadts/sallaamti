<?php

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use App\Support\LeadHolders;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;

// Owner, 30 Dec 2026: an unassigned lead whose client paid later: the admin
// lead page shows who held / worked on it and gives it back in one tap.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function lhUser(string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name, 'is_active' => true, 'email_verified_at' => now()]);
    $u->assignRole($role);

    return $u;
}

test('the lead page lists who held the lead and gives it back to the last holder', function () {
    $admin = lhUser('admin', 'Office Admin');
    $first = lhUser('matchmaker', 'First Counselor');
    $last = lhUser('matchmaker', 'Last Counselor');

    $member = User::factory()->create();
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Karachi', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03009990001']);
    $lead = Lead::create(['name' => 'Paid Later', 'phone' => '03009990002', 'nikah_profile_id' => $profile->id]);

    $this->actingAs($admin);
    $lead->update(['assigned_to' => $first->id]);
    $lead->update(['assigned_to' => $last->id]);
    $this->actingAs($last)->post(route('admin.leads.contact', $lead), ['action' => 'call']);
    $this->actingAs($admin);
    $lead->update(['assigned_to' => null]);
    $profile->forceFill(['payment_status' => 'submitted'])->save();

    $holders = LeadHolders::for($lead->fresh());
    expect($holders->pluck('user.name')->all())->toContain('First Counselor', 'Last Counselor')
        ->and($holders->pluck('user.name'))->not->toContain('Office Admin')
        ->and(LeadHolders::suggested($holders)['user']->id)->toBe($last->id);

    $this->get(route('admin.leads.show', $lead))->assertOk()
        ->assertSee('Who worked on this lead')
        ->assertSee('A fee receipt is waiting')
        ->assertSee('Give back to Last Counselor');

    $this->post(route('admin.leads.assign-back', $lead), ['counselor_id' => $last->id])->assertSessionHas('status');
    expect((int) $lead->fresh()->assigned_to)->toBe($last->id);
});

test('a closed lead opens again for the old holder; a stranger is refused', function () {
    $admin = lhUser('admin', 'Office Admin');
    $nc = lhUser('matchmaker', 'Old Holder');
    $stranger = lhUser('matchmaker', 'Never Held');
    $lead = Lead::create(['name' => 'Closed One', 'phone' => '03009990003']);

    $this->actingAs($admin);
    $lead->update(['assigned_to' => $nc->id]);
    $lead->update(['status' => 'closed']);
    expect($lead->fresh()->assigned_to)->toBeNull();

    $this->post(route('admin.leads.assign-back', $lead), ['counselor_id' => $stranger->id])->assertSessionHas('error');
    $this->post(route('admin.leads.assign-back', $lead), ['counselor_id' => $nc->id])->assertSessionHas('status');

    $lead->refresh();
    expect((int) $lead->assigned_to)->toBe($nc->id)->and($lead->status)->not->toBe('closed');
});

test('a lead nobody worked on says so', function () {
    $admin = lhUser('admin', 'Office Admin');
    $lead = Lead::create(['name' => 'Own Profile', 'phone' => '03009990004']);

    $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()
        ->assertSee('No counselor or CR has held or worked on this lead yet');
});

test('an admin account that also has the counselor role is not listed', function () {
    $admin = lhUser('admin', 'Office Admin');
    $admin->assignRole('matchmaker');
    $nc = lhUser('matchmaker', 'Gull Counselor');
    $this->actingAs($admin);
    $lead = Lead::create(['name' => 'From Admin', 'phone' => '03009990005', 'assigned_to' => $admin->id, 'created_by' => $admin->id]);
    $lead->update(['assigned_to' => $nc->id]);

    expect(LeadHolders::for($lead->fresh())->pluck('user.name')->all())->toBe(['Gull Counselor']);
    $this->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('Give to Office Admin');
});
