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
