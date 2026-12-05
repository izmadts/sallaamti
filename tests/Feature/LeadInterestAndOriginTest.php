<?php

use App\Models\Lead;
use App\Models\User;

// Owner (5 Dec 2026): the leads table shows what each lead is for and where
// and when it was created, so the lead manager understands every lead.

function leadAdmin(): User
{
    test()->seed(\Database\Seeders\RoleSeeder::class);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    return $admin;
}

test('a lead added in the admin panel records its purpose and origin', function () {
    $admin = leadAdmin();

    $this->actingAs($admin)->post(route('admin.leads.store'), [
        'name' => 'Quran Parent', 'phone' => '03001112233', 'source' => 'facebook', 'interest' => 'quran',
    ])->assertRedirect();

    $lead = Lead::where('name', 'Quran Parent')->firstOrFail();
    expect($lead->interest)->toBe('quran')->and($lead->origin)->toBe('admin_panel');
});

test('leads default to nikah and the origin comes from the channel', function () {
    $nc = User::factory()->create(['is_active' => true]);
    $this->seed(\Database\Seeders\RoleSeeder::class);
    $nc->assignRole('matchmaker');

    $this->actingAs($nc)->postJson('/api/v1/matchmaker/clients', ['name' => 'App Client', 'phone' => '03004445566', 'source' => 'whatsapp'])
        ->assertSuccessful();

    $lead = Lead::where('name', 'App Client')->firstOrFail();
    expect($lead->interest)->toBe('nikah')->and($lead->origin)->toBe('nc_app');
});

test('the leads table shows purpose, origin and time and filters by them', function () {
    $admin = leadAdmin();
    $quran = Lead::create(['name' => 'Quran Lead', 'interest' => 'quran', 'origin' => 'website', 'created_by' => $admin->id]);
    Lead::create(['name' => 'Nikah Lead', 'origin' => 'nc_app', 'created_by' => $admin->id]);

    $this->actingAs($admin)->get(route('admin.leads.index'))->assertOk()
        ->assertSee('Lead for · From')->assertSee('Counselor app')->assertSee($quran->created_at->format('d M Y, g:i a'));

    $this->actingAs($admin)->get(route('admin.leads.index', ['interest' => 'quran']))->assertOk()
        ->assertSee('Quran Lead')->assertDontSee('Nikah Lead');
    $this->actingAs($admin)->get(route('admin.leads.index', ['origin' => 'nc_app']))->assertOk()
        ->assertSee('Nikah Lead')->assertDontSee('Quran Lead');
});

test('public pages render after the text clean-up, with the whatsapp group in the footer', function () {
    // Blank setting: the official group is used (another test may have set one).
    \App\Models\Setting::set('challenge_whatsapp_group', '', 'social');
    foreach (['/', '/about'] as $url) {
        $this->get($url)->assertOk()->assertSee('chat.whatsapp.com/DV0lQQZAiluBqqEMZl1sLf');
    }
    $this->get('/about')->assertSee('Helping Those in Need');
});
