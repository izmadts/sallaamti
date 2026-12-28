<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 29 Dec 2026: "New Nikah Profile" in the counselor's menu: the
// client's details first, then straight into the profile wizard.
class NewNikahProfileButtonTest extends TestCase
{
    use RefreshDatabase;

    private function nc(): User
    {
        $user = User::create(['name' => 'Counselor', 'email' => 'nc-nnp@example.test', 'password' => Hash::make('Test-Pass-123')]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $user->assignRole('matchmaker');

        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    public function test_the_menu_button_makes_the_client_and_opens_the_wizard(): void
    {
        $nc = $this->nc();

        $this->actingAs($nc)->get(route('dashboard.matchmaker'))->assertOk()
            ->assertSee(route('matchmaker.clients.create', ['profile' => 1]), false)->assertSee('New Nikah Profile');
        $this->actingAs($nc)->get(route('matchmaker.clients.create', ['profile' => 1]))->assertOk()
            ->assertSee('name="then_profile"', false)->assertSee('Next: profile wizard');
        // Plain Add Client stays as it was.
        $this->actingAs($nc)->get(route('matchmaker.clients.create'))->assertOk()->assertDontSee('name="then_profile"', false);

        $this->actingAs($nc)->post(route('matchmaker.clients.store'), [
            'name' => 'Ayesha Test', 'phone' => '03451234567', 'gender' => 'female', 'source' => 'phone', 'then_profile' => 1,
        ])->assertRedirect(route('matchmaker.nikah.profiles.create.step', 'account'));

        $lead = Lead::where('phone', '03451234567')->firstOrFail();
        $this->assertSame($nc->id, (int) $lead->assigned_to);
        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $lead->id, 'event_type' => 'registration_started']);

        // The same number again (already my client, no profile): straight on to the wizard.
        $this->actingAs($nc)->post(route('matchmaker.clients.store'), [
            'name' => 'Ayesha Test', 'phone' => '0345-1234567', 'source' => 'phone', 'then_profile' => 1,
        ])->assertRedirect(route('matchmaker.nikah.profiles.create.step', 'account'));
        $this->assertSame(1, Lead::count());
    }
}
