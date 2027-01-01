<?php

use App\Models\CommissionLedgerEntry;
use App\Models\CommissionWithdrawal;
use App\Models\MatchmakerApplication;
use App\Models\NcDailyReport;
use App\Models\Setting;
use App\Models\User;
use App\Support\NcWork;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

// Owner, 1 Jan 2027: a daily report before going Offline (NC app build 36+),
// and a withdrawal request once approved commission reaches the minimum.

beforeEach(function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-29 05:00:00', 'UTC'));
});

function ncUser(string $role = 'matchmaker'): User
{
    static $n = 0;
    $n++;
    $u = User::factory()->create(['email' => "nc-dr-$n@example.test"]);
    $u->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
    $u->assignRole($role);

    return $u;
}

function onlineNc(): User
{
    $nc = ncUser();
    NcWork::profile($nc)->update(['consent_at' => now()]);
    \App\Support\NcPresence::change($nc, 'online', []);

    return $nc;
}

function approvedEntry(User $nc, float $amount): CommissionLedgerEntry
{
    $lead = \App\Models\Lead::create(['name' => 'Client', 'phone' => '0300999'.random_int(1000, 9999), 'status' => 'verified', 'assigned_to' => $nc->id]);

    return CommissionLedgerEntry::create([
        'matchmaker_id' => $nc->id, 'source_type' => \App\Models\Lead::class, 'source_id' => $lead->id,
        'rule_type' => 'verified_profile', 'tier_at_time' => 'certified', 'rate_type' => 'fixed', 'rate_value' => $amount,
        'base_amount' => $amount, 'commission_amount' => $amount, 'status' => 'approved', 'approved_at' => now(),
    ]);
}

test('build 36 must send the daily report before going Offline; older builds go straight off', function () {
    $nc = onlineNc();

    $this->actingAs($nc, 'sanctum')->withHeader('X-App-Build', '36')
        ->postJson('/api/v1/matchmaker/presence', ['state' => 'offline'])
        ->assertStatus(409)->assertJsonPath('code', 'daily_report_required')
        ->assertJsonStructure(['report' => ['figures' => [['key', 'label', 'count']]]]);

    $this->actingAs($nc, 'sanctum')->withHeader('X-App-Build', '36')
        ->postJson('/api/v1/matchmaker/daily-report', ['note' => ''])->assertStatus(422);
    $this->actingAs($nc, 'sanctum')->withHeader('X-App-Build', '36')
        ->postJson('/api/v1/matchmaker/daily-report', ['note' => 'Called 5 new leads, 2 will make accounts tomorrow.'])
        ->assertOk()->assertJsonPath('submitted', true);

    $this->actingAs($nc, 'sanctum')->withHeader('X-App-Build', '36')
        ->postJson('/api/v1/matchmaker/presence', ['state' => 'offline'])->assertOk();
    expect(NcDailyReport::where('user_id', $nc->id)->first()->figures)->not->toBeEmpty();

    $old = onlineNc();
    $this->actingAs($old, 'sanctum')->withHeader('X-App-Build', '35')
        ->postJson('/api/v1/matchmaker/presence', ['state' => 'offline'])->assertOk();
});

test('the admin sees the daily report on NC Attendance', function () {
    $nc = onlineNc();
    $this->actingAs($nc, 'sanctum')->postJson('/api/v1/matchmaker/daily-report', ['note' => 'Good day, 3 accounts made.'])->assertOk();

    $admin = ncUser('admin');
    $this->actingAs($admin, 'web')->get(route('admin.nc-attendance.index'))->assertOk()->assertSee('Good day, 3 accounts made.');
});

test('a counselor can withdraw once approved commission reaches the admin minimum', function () {
    $nc = ncUser();
    MatchmakerApplication::create(['user_id' => $nc->id, 'full_name' => 'NC', 'guardian_name' => 'G', 'gender' => 'female', 'age' => 30, 'marital_status' => 'married', 'qualification' => 'bachelors', 'selfie_photo' => 'x.jpg', 'level' => 'nikah_counselor', 'mobile_number' => '03009991111', 'status' => 'certified',
        'payout_method' => 'jazzcash', 'payout_account_title' => 'NC', 'payout_account_number' => '03009991111']);
    approvedEntry($nc, 600);

    $this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/withdrawals')
        ->assertOk()->assertJsonPath('minimum', 1000)->assertJsonPath('can_request', false)->assertJsonPath('remaining_to_minimum', 400);
    $this->actingAs($nc, 'sanctum')->postJson('/api/v1/matchmaker/withdrawals')->assertStatus(422);

    approvedEntry($nc, 500);
    $this->actingAs($nc, 'sanctum')->postJson('/api/v1/matchmaker/withdrawals')->assertCreated()
        ->assertJsonPath('open_request.amount', 1100)->assertJsonPath('can_request', false);
    // No second request while one waits; the same entries can't be asked twice.
    $this->actingAs($nc, 'sanctum')->postJson('/api/v1/matchmaker/withdrawals')->assertStatus(422);

    $w = CommissionWithdrawal::first();
    $admin = ncUser('admin');
    $this->actingAs($admin, 'web')->get(route('admin.commissions.withdrawals'))->assertOk()->assertSee('1,100');
    $this->actingAs($admin, 'web')->post(route('admin.commissions.withdrawals.paid', $w), ['payment_reference' => 'TID123'])->assertRedirect();

    expect($w->fresh()->status)->toBe('paid')
        ->and(CommissionLedgerEntry::where('matchmaker_id', $nc->id)->where('status', 'paid')->count())->toBe(2);
    Notification::assertSentTo($nc, \App\Notifications\CommissionWithdrawalUpdate::class);
});

test('a rejected request frees the money; the admin sets the minimum', function () {
    Setting::set('nc_min_withdraw', 500, 'payment');
    $nc = ncUser();
    MatchmakerApplication::create(['user_id' => $nc->id, 'full_name' => 'NC', 'guardian_name' => 'G', 'gender' => 'female', 'age' => 30, 'marital_status' => 'married', 'qualification' => 'bachelors', 'selfie_photo' => 'x.jpg', 'level' => 'nikah_counselor', 'mobile_number' => '03009992222', 'status' => 'certified',
        'payout_method' => 'easypaisa', 'payout_account_number' => '03009992222']);
    approvedEntry($nc, 600);

    $this->actingAs($nc, 'sanctum')->postJson('/api/v1/matchmaker/withdrawals')->assertCreated();
    $w = CommissionWithdrawal::first();
    $admin = ncUser('admin');
    $this->actingAs($admin, 'web')->post(route('admin.commissions.withdrawals.reject', $w), ['reject_reason' => 'Wrong number'])->assertRedirect();

    $this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/withdrawals')
        ->assertJsonPath('can_request', true)->assertJsonPath('available', 600);
});
