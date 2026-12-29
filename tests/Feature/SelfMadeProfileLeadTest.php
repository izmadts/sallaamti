<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 29 Dec 2026: a member's own Nikah profile (app / website) gets an
// unassigned lead, so the office finds them in Admin > Leads.
class SelfMadeProfileLeadTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function member(string $name, ?string $phone, string $role = 'member'): User
    {
        self::$seq++;
        $u = User::create(['name' => $name, 'email' => "self{$this::$seq}@example.test", 'password' => Hash::make('Test-Pass-123')]);
        $u->forceFill(['is_active' => true, 'email_verified_at' => now(), 'phone' => $phone, 'gender' => 'male'])->save();
        $u->assignRole($role);

        return $u;
    }

    private function profile(User $member, array $attrs = []): NikahProfile
    {
        return NikahProfile::create($attrs + ['user_id' => $member->id, 'age' => 28, 'city' => 'Karachi', 'public_token' => 'stok' . (++self::$seq)]);
    }

    public function test_a_member_made_profile_gets_an_unassigned_lead(): void
    {
        $m = $this->member('Test Member', '03009990120');
        $p = $this->profile($m, ['verification_status' => 'pending']);

        $lead = Lead::where('nikah_profile_id', $p->id)->sole();
        $this->assertNull($lead->assigned_to);
        $this->assertSame('pending_payment', $lead->status);
        $this->assertSame('3009990120', $lead->phone_key);
        $this->assertSame('Test Member', $lead->name);
        $this->assertSame('Karachi', $lead->city);

        // Verified later: the lead follows, and no second lead.
        $p->update(['verification_status' => 'verified']);
        $this->assertSame('verified', $lead->fresh()->status);
        $this->assertSame(1, Lead::count());

        // Admin's user page now finds it.
        $admin = $this->member('Admin', null, 'admin');
        $this->actingAs($admin)->get(route('admin.users.show', $m))->assertOk()->assertSee('Lead #' . $lead->id);
    }

    public function test_an_existing_lead_is_used_not_a_second_one(): void
    {
        $byPhone = Lead::create(['name' => 'From ad', 'phone' => '+92 300 9990121', 'source' => 'facebook', 'status' => 'new']);
        $p1 = $this->profile($this->member('A', '03009990121'));
        $this->assertSame($p1->id, $byPhone->fresh()->nikah_profile_id);

        $m2 = $this->member('B', null);
        $byEmail = Lead::create(['name' => 'Form', 'email' => strtoupper($m2->email), 'source' => 'website', 'status' => 'new']);
        $p2 = $this->profile($m2);
        $this->assertSame($p2->id, $byEmail->fresh()->nikah_profile_id);

        $this->assertSame(2, Lead::count());
    }

    public function test_a_real_lead_for_the_same_person_takes_over_the_waiting_one(): void
    {
        $m = $this->member('Test Member Two', '03009990122');
        $p = $this->profile($m, ['verification_status' => 'pending']);
        $auto = Lead::where('nikah_profile_id', $p->id)->sole();

        // e.g. the morning Facebook import, or the office adding the person.
        $nc = $this->member('NC', '03000000009', 'matchmaker');
        $real = Lead::create(['name' => 'From FB', 'phone' => '+92 300 9990122', 'source' => 'facebook', 'status' => 'new', 'assigned_to' => $nc->id]);

        $this->assertNull(Lead::find($auto->id));
        $this->assertSame($p->id, (int) $real->fresh()->nikah_profile_id);
        $this->assertSame('pending_payment', $real->fresh()->status);
        $this->assertSame(1, Lead::count());

        // Once a counselor holds the own-profile lead, it stays.
        $m2 = $this->member('Held', '03009990123');
        $p2 = $this->profile($m2);
        $held = Lead::where('nikah_profile_id', $p2->id)->sole();
        $held->update(['assigned_to' => $nc->id]);
        Lead::create(['name' => 'Again', 'email' => $m2->email, 'source' => 'facebook', 'status' => 'new']);
        $this->assertNotNull(Lead::find($held->id));
    }

    public function test_staff_made_and_demo_profiles_get_no_lead_here(): void
    {
        $nc = $this->member('NC', '03000000001', 'matchmaker');
        $this->profile($this->member('Walk-in', '03000000002'), ['created_by' => $nc->id]);
        $this->profile($this->member('Demo', '03000000003'), ['is_demo' => true]);

        $this->assertSame(0, Lead::count());
    }

    public function test_command_fills_old_profiles_and_dry_run_writes_nothing(): void
    {
        $m = $this->member('Old member', '03111111111');
        $p = NikahProfile::withoutEvents(fn () => $this->profile($m, ['verification_status' => 'pending']));
        $this->assertSame(0, Lead::count());

        $this->artisan('leads:self-made-profiles', ['--dry-run' => true])->expectsOutputToContain('Would give 1 profile(s) a lead.')->assertSuccessful();
        $this->assertSame(0, Lead::count());

        $this->artisan('leads:self-made-profiles')->expectsOutputToContain('Gave 1 profile(s) a lead.')->assertSuccessful();
        $this->assertSame($p->id, Lead::sole()->nikah_profile_id);

        $this->artisan('leads:self-made-profiles')->expectsOutputToContain('Gave 0 profile(s) a lead.')->assertSuccessful();
    }
}
