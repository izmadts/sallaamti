<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 29 Dec 2026: the counselor / CR client list is laid out like Admin > Leads.
class NcClientsListLikeAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    public function test_cards_chips_and_filters_like_the_admin_list(): void
    {
        $nc = User::create(['name' => 'Counselor', 'email' => 'nc-list@example.test', 'password' => Hash::make('Test-Pass-123')]);
        $nc->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $nc->assignRole('matchmaker');
        $other = User::create(['name' => 'Other', 'email' => 'other-list@example.test', 'password' => Hash::make('Test-Pass-123')]);

        Lead::create(['name' => 'Lahore New', 'phone' => '03451111111', 'city' => 'Lahore', 'source' => 'manual', 'status' => 'new', 'assigned_to' => $nc->id, 'interest' => 'nikah']);
        Lead::create(['name' => 'Multan Follow', 'phone' => '03452222222', 'city' => 'Multan', 'source' => 'manual', 'status' => 'contacted', 'assigned_to' => $nc->id, 'interest' => 'quran']);
        Lead::create(['name' => 'Not Mine', 'phone' => '03453333333', 'city' => 'Lahore', 'source' => 'manual', 'status' => 'new', 'assigned_to' => $other->id]);

        $this->actingAs($nc)->get(route('matchmaker.clients.index'))->assertOk()
            ->assertSee('How to work a lead')->assertSee('All leads')->assertSee('Lead for')
            ->assertSee('Lahore New')->assertSee('Multan Follow')->assertDontSee('Not Mine');

        // Old single-status links still work; the form sends status[].
        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['status' => 'new']))->assertSee('Lahore New')->assertDontSee('Multan Follow');
        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['status' => ['new', 'contacted']]))->assertSee('Lahore New')->assertSee('Multan Follow');
        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['city' => 'Multan']))->assertSee('Multan Follow')->assertDontSee('Lahore New');
        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['interest' => 'quran']))->assertSee('Multan Follow')->assertDontSee('Lahore New');
        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['sort' => 'follow_up']))->assertOk();

        // The counselor guide explains the panel as it is now (29 Dec 2026).
        $this->actingAs($nc)->get(route('guide.index'))->assertOk()->assertSee('My Clients, Explained')->assertSee('Online, Break, Offline');
    }
}
