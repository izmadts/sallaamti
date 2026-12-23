<?php

use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RoleSeeder;

// Owner (23 Dec 2026): the City dropdown lists cities A-Z, and "Assigned To"
// can show only the leads nobody has been given yet.

function filterAdmin(): User
{
    test()->seed(RoleSeeder::class);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    return $admin;
}

test('the city dropdown is sorted A-Z', function () {
    $admin = filterAdmin();
    foreach (['Multan', 'lahore', 'Abbottabad'] as $i => $city) {
        Lead::create(['name' => "Lead {$i}", 'phone' => "0300111000{$i}", 'source' => 'facebook', 'city' => $city, 'status' => 'new']);
    }

    $this->actingAs($admin)->get(route('admin.leads.index'))
        ->assertOk()
        ->assertSeeInOrder(['Abbottabad (1 open)', 'lahore (1 open)', 'Multan (1 open)']);
});

test('assigned to "Unassigned" shows only leads without a counselor', function () {
    $admin = filterAdmin();
    Lead::create(['name' => 'Nobody Has Me', 'phone' => '03002220001', 'source' => 'facebook', 'status' => 'new']);
    Lead::create(['name' => 'Already Given', 'phone' => '03002220002', 'source' => 'facebook', 'status' => 'new', 'assigned_to' => $admin->id]);

    $this->actingAs($admin)->get(route('admin.leads.index', ['assigned_to' => 'none']))
        ->assertOk()
        ->assertSee('Nobody Has Me')
        ->assertDontSee('Already Given');
});

test('the bulk button can unassign selected leads', function () {
    $admin = filterAdmin();
    $nc = User::factory()->create(['is_active' => true]);
    $lead = Lead::create(['name' => 'Take Me Back', 'phone' => '03003330001', 'source' => 'facebook', 'status' => 'new', 'assigned_to' => $nc->id]);

    $this->actingAs($admin)->post(route('admin.leads.bulk-assign'), ['lead_ids' => [$lead->id], 'counselor_id' => 'none'])
        ->assertRedirect()
        ->assertSessionHas('status', '1 lead(s) unassigned.');

    expect($lead->fresh()->assigned_to)->toBeNull();
});

test('the phone card shows city, who it is for, gender, fee readiness and the last note', function () {
    $admin = filterAdmin();
    Lead::create(['name' => 'Card Lead', 'phone' => '03004440001', 'source' => 'facebook', 'status' => 'new', 'city' => 'Multan', 'gender' => 'male',
        'notes' => "Meta lead form: Nikah v13m | 23 Dec 2026 08:54 | Shehar: Multan | Kis ke liye: daughter | Umar: 25 34 | Fee: Haan, aaj hi (fee ke saath)\nKal call karni hai"]);

    $this->actingAs($admin)->get(route('admin.leads.index'))
        ->assertOk()
        ->assertSee('📍 Multan · Beti · Facebook', false)
        ->assertSee('Mard')
        ->assertSee('💵 Aaj fee', false)
        ->assertSee('📝 Kal call karni hai', false);
});

test('quick status buttons set today, tomorrow and close', function () {
    $admin = filterAdmin();
    $lead = Lead::create(['name' => 'Quick Lead', 'phone' => '03005550001', 'source' => 'facebook', 'status' => 'new']);

    $this->actingAs($admin)->get(route('admin.leads.index'))->assertSee('📞 Aaj rabta', false)->assertSee('✖ Close', false);

    $this->actingAs($admin)->post(route('admin.leads.quick-status', $lead), ['action' => 'today'])->assertRedirect();
    $lead->refresh();
    expect($lead->status)->toBe('contacted')->and($lead->next_follow_up_at->isToday())->toBeTrue();

    $this->actingAs($admin)->post(route('admin.leads.quick-status', $lead), ['action' => 'tomorrow'])->assertRedirect();
    expect($lead->fresh()->next_follow_up_at->isTomorrow())->toBeTrue();

    $this->actingAs($admin)->post(route('admin.leads.quick-status', $lead), ['action' => 'close'])->assertRedirect();
    expect($lead->fresh()->status)->toBe('closed');

    $this->actingAs($admin)->post(route('admin.leads.quick-status', $lead), ['action' => 'bogus'])->assertSessionHasErrors('action');
});

test('quick follow-up keeps a status the system set', function () {
    $admin = filterAdmin();
    $lead = Lead::create(['name' => 'Paying Lead', 'phone' => '03005550002', 'source' => 'facebook', 'status' => 'pending_payment']);

    $this->actingAs($admin)->post(route('admin.leads.quick-status', $lead), ['action' => 'tomorrow'])->assertRedirect();
    expect($lead->fresh()->status)->toBe('pending_payment');
});
