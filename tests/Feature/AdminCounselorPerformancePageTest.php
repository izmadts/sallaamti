<?php

use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\MatchmakerApplication;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;

// Owner, 2 Jan 2027: Admin > Nikah Counselors shows the team's performance
// for a period (compared with the one before), a leaderboard with payout
// accounts, stage chips and search.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    PermissionCatalog::ensureSeeded();
});

function perfUser(string $role): User
{
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $u->assignRole($role);

    return $u;
}

function perfCounselor(string $name, string $phone): User
{
    $nc = perfUser('matchmaker');
    $nc->update(['name' => $name]);
    MatchmakerApplication::create(['user_id' => $nc->id, 'full_name' => $name, 'guardian_name' => 'G', 'gender' => 'female', 'age' => 30,
        'marital_status' => 'married', 'qualification' => 'bachelors', 'selfie_photo' => 'x.jpg', 'level' => 'nikah_counselor',
        'mobile_number' => $phone, 'status' => 'certified', 'counselor_code' => 'NC-' . substr($phone, -4),
        'payout_method' => 'jazzcash', 'payout_account_title' => $name, 'payout_account_number' => $phone]);

    return $nc;
}

it('shows the period cards and ranks counselors by verified clients', function () {
    $admin = perfUser('admin');
    $sana = perfCounselor('Sana Counselor', '03009993001');
    $hina = perfCounselor('Hina Counselor', '03009993002');

    foreach ([$sana, $sana, $hina] as $i => $nc) {
        $lead = Lead::create(['name' => "Client $i", 'phone' => '0300999310' . $i, 'source' => 'facebook', 'status' => 'verified', 'assigned_to' => $nc->id]);
        $lead->forceFill(['assigned_at' => now()])->save();
        LeadStatusChange::create(['lead_id' => $lead->id, 'from_status' => 'pending_payment', 'to_status' => 'verified', 'assigned_to' => $nc->id, 'changed_at' => now()]);
    }

    $html = $this->actingAs($admin, 'web')->get(route('admin.matchmaker-applications.index', ['range' => 'today']))
        ->assertOk()
        ->assertSee('Team performance')
        ->assertSee('Leads given')
        ->assertSee('Verified')
        ->assertSee('03009993001') // payout account for someone who can see commissions
        ->getContent();

    // Sana (2 verified) comes before Hina (1).
    expect(strpos($html, 'Sana Counselor'))->toBeLessThan(strpos($html, 'Hina Counselor'));
});

it('hides payout accounts from staff without the commissions permission', function () {
    perfCounselor('Sana Counselor', '03009993011');
    $staff = perfUser('matchmaker');
    $staff->givePermissionTo('matchmaker-applications.view');

    $this->actingAs($staff, 'web')->get(route('admin.matchmaker-applications.index'))
        ->assertOk()
        ->assertSee('Payout accounts: commissions permission only')
        ->assertDontSee('No payout account on file');
});

it('searches applications by name or phone and works with custom dates', function () {
    $admin = perfUser('admin');
    perfCounselor('Sana Counselor', '03009993021');
    perfCounselor('Hina Counselor', '03009993022');

    $this->actingAs($admin, 'web')->get(route('admin.matchmaker-applications.index', ['q' => '3022', 'status' => 'certified']))
        ->assertOk()->assertSee('NC-3022')->assertDontSee('NC-3021');

    $this->actingAs($admin, 'web')->get(route('admin.matchmaker-applications.index', ['range' => 'custom', 'from' => now()->subDays(10)->toDateString(), 'to' => now()->toDateString()]))
        ->assertOk()->assertSee('Custom dates');
});
