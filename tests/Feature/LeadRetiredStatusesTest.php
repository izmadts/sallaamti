<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadCloseRequest;
use App\Models\LeadStatusChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 29 Dec 2026: "Wrong Number" and "Not Interested" removed as lead
// statuses on the website and both apps; such leads are Closed with the old
// status as the reason. "Registered" now counts Account Created too.
class LeadRetiredStatusesTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function user(string $role): User
    {
        self::$seq++;
        $user = User::create(['name' => ucfirst($role) . ' ' . self::$seq, 'email' => $role . '-lrs-' . self::$seq . '@example.test', 'password' => Hash::make('Test-Pass-123')]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }

    private function lead(User $nc, string $status): Lead
    {
        $lead = Lead::create(['name' => 'Client ' . (++self::$seq), 'phone' => '0345123' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT), 'source' => 'manual', 'assigned_to' => $nc->id, 'created_by' => $nc->id]);
        $lead->forceFill(['status' => $status])->saveQuietly();

        return $lead;
    }

    public function test_the_migration_closes_old_leads_and_keeps_the_old_status_as_the_reason(): void
    {
        $nc = $this->user('matchmaker');
        $wrong = $this->lead($nc, 'number_not_valid');
        $no = $this->lead($nc, 'not_interested');
        $open = $this->lead($nc, 'reached');
        $request = LeadCloseRequest::create(['lead_id' => $open->id, 'requested_by' => $nc->id, 'from_status' => 'reached', 'to_status' => 'not_interested', 'reason' => 'They said no twice', 'state' => 'pending']);

        (require database_path('migrations/2026_12_29_200000_retire_wrong_number_not_interested_statuses.php'))->up();

        $this->assertSame('closed', $wrong->fresh()->status);
        $this->assertSame('closed', $no->fresh()->status);
        $this->assertSame('reached', $open->fresh()->status);
        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $wrong->id, 'event_type' => 'status_changed']);
        $this->assertTrue(LeadStatusChange::where('lead_id', $no->id)->where('from_status', 'not_interested')->where('to_status', 'closed')->exists());
        $this->assertSame('closed', $request->fresh()->to_status);
        $this->assertSame('Not Interested: They said no twice', $request->fresh()->reason);
    }

    public function test_the_forms_no_longer_offer_them(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc, 'reached');

        $this->actingAs($nc)->get(route('matchmaker.clients.show', $lead))->assertOk()
            ->assertDontSee('<option value="not_interested"', false)->assertDontSee('<option value="number_not_valid"', false)
            ->assertSee('Wrong number');
        $this->actingAs($this->user('admin'))->get(route('admin.leads.show', $lead))->assertOk()
            ->assertDontSee('<option value="number_not_valid"', false);
    }

    public function test_an_admin_closing_with_an_old_status_gets_closed(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc, 'reached');
        $this->actingAs($this->user('admin'))->put(route('admin.leads.update', $lead), [
            'name' => $lead->name, 'phone' => $lead->phone, 'source' => 'manual', 'status' => 'number_not_valid',
        ])->assertRedirect();
        $this->assertSame('closed', $lead->fresh()->status);
    }

    public function test_a_counselor_sees_the_admins_lead_facts_without_admin_buttons(): void
    {
        $nc = $this->user('matchmaker');
        $member = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'gender' => 'female']);
        $profile = \App\Models\NikahProfile::create(['user_id' => $member->id, 'age' => 26, 'city' => 'Multan', 'payment_status' => 'submitted']);
        $lead = $this->lead($nc, 'pending_payment');
        $lead->forceFill(['nikah_profile_id' => $profile->id, 'city' => 'Multan', 'gender' => 'female', 'notes' => 'Call after Asr'])->saveQuietly();
        $bare = $this->lead($nc, 'reached');

        $this->actingAs($nc)->get(route('matchmaker.clients.index'))->assertOk()
            ->assertSee('#' . $profile->id . ' · Profile pending')
            ->assertSee('Fee sent, admin checking')
            ->assertSee('No profile yet')
            ->assertSee('Follow-ups 0/3')
            ->assertSee('Call after Asr')
            ->assertSee($nc->name);

        $this->actingAs($nc)->get(route('matchmaker.clients.show', $lead))->assertOk()
            ->assertSee('Nikah profile #' . $profile->id)
            ->assertSee('The admin is checking the fee receipt.')
            ->assertDontSee('Verify now')
            ->assertDontSee(route('admin.nikah.show', $profile));
        $this->actingAs($nc)->get(route('matchmaker.clients.show', $bare))->assertOk()->assertSee('No profile yet');

        // The NC app gets the same facts (new keys only).
        $row = collect($this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/clients')->assertOk()->json('clients'))->firstWhere('id', $lead->id);
        $this->assertSame($profile->id, $row['facts']['profile']['id']);
        $this->assertTrue($row['facts']['profile']['fee_sent']);
        $this->assertSame('Call after Asr', $row['facts']['last_note']);
        $this->assertSame($nc->name, $row['facts']['created_by']);
        $this->actingAs($nc, 'sanctum')->getJson("/api/v1/matchmaker/clients/{$bare->id}")->assertOk()
            ->assertJsonPath('client.facts.profile', null);
    }

    // Owner, 28 Dec 2026: a stage tag on every lead and the profile button.
    public function test_every_lead_shows_where_the_client_is_and_the_profile_button(): void
    {
        $nc = $this->user('matchmaker');
        $fresh = $this->lead($nc, 'new');
        $account = $this->lead($nc, 'account_registered');
        $member = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'gender' => 'male']);
        $profile = \App\Models\NikahProfile::create(['user_id' => $member->id, 'age' => 30, 'city' => 'Lahore', 'payment_status' => 'confirmed', 'verification_status' => 'verified']);
        $verified = $this->lead($nc, 'verified');
        $verified->forceFill(['nikah_profile_id' => $profile->id])->saveQuietly();

        $this->assertSame('no_account', $fresh->clientStage()['key']);
        $this->assertSame('account', $account->clientStage()['key']);
        $this->assertSame('verified', $verified->fresh()->clientStage()['key']);

        $this->actingAs($nc)->get(route('matchmaker.clients.index'))->assertOk()
            ->assertSee('No account yet')->assertSee('Account made, no profile yet')
            ->assertSee('Make profile')->assertSee(route('matchmaker.clients.convert', $fresh))
            ->assertSee('Profile #' . $profile->id)
            ->assertSee('Account Created · 1');
        $this->actingAs($this->user('admin'))->get(route('admin.leads.index'))->assertOk()->assertSee('Account made, no profile yet');

        $row = collect($this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/clients')->json('clients'))->firstWhere('id', $verified->id);
        $this->assertSame('verified', $row['facts']['stage']['key']);
    }

    public function test_registered_counts_account_created_too(): void
    {
        $nc = $this->user('matchmaker');
        $this->lead($nc, 'account_registered');
        $this->lead($nc, 'pending_payment');
        $this->lead($nc, 'reached');

        $this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/clients?registered=1')
            ->assertOk()->assertJsonCount(2, 'clients')->assertJsonPath('stats.registered', 2);
        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['registered' => 1]))->assertOk()
            ->assertSee('Account made: Account Created, Payment Pending, Verified');
    }
}
