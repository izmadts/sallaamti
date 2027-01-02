<?php

use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\NikahProfile;
use App\Models\User;
use App\Support\NcStats;
use App\Support\ProfileVerification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// Owner, 2 Jan 2027: "today verified correct show nai ho rhy".

beforeEach(function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);
    // Saturday 2 Jan 2027, 14:00 in Pakistan.
    $this->travelTo(Carbon::parse('2027-01-02 09:00:00', 'UTC'));
});

function vcUser(string $role, string $phone): User
{
    $user = User::create(['name' => ucfirst($role) . ' ' . $phone, 'email' => $phone . '@example.test', 'password' => Hash::make('Test-Pass-123'), 'phone' => $phone]);
    $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
    $user->assignRole($role);

    return $user;
}

function vcVerifiedToday(User $nc, string $phone): array
{
    $member = vcUser('member', $phone);
    $lead = Lead::create(['name' => 'Client', 'phone' => $phone, 'city' => 'Lahore', 'gender' => 'male', 'source' => 'facebook', 'status' => 'new', 'interest' => 'nikah', 'assigned_to' => $nc->id, 'created_by' => $nc->id]);
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03009990999']);
    $profile->forceFill(['payment_status' => 'confirmed'])->save();
    ProfileVerification::approve($profile->fresh());

    return [$lead->fresh(), $profile->fresh()];
}

function vcVerifiedCount(User $nc): int
{
    return (int) collect(NcStats::overview($nc, NcStats::range('today'))['period'])->firstWhere('key', 'verified')['count'];
}

it('counts a profile verified today for the counselor holding its lead', function () {
    $nc = vcUser('matchmaker', '03009990101');
    [$lead] = vcVerifiedToday($nc, '03009990201');

    expect($lead->status)->toBe('verified')
        ->and(vcVerifiedCount($nc))->toBe(1);

    $this->artisan('nc:verified-check')->expectsOutputToContain('Everything counts correctly.')->assertSuccessful();
});

it('finds a verified profile whose Verified row is missing and adds it with --fix', function () {
    $nc = vcUser('matchmaker', '03009990102');
    [$lead] = vcVerifiedToday($nc, '03009990202');
    LeadStatusChange::where('lead_id', $lead->id)->where('to_status', 'verified')->delete();
    expect(vcVerifiedCount($nc))->toBe(0);

    $this->artisan('nc:verified-check')->expectsOutputToContain('MISSING')->assertSuccessful();
    $this->artisan('nc:verified-check --fix')->expectsOutputToContain('Added 1 missing')->assertSuccessful();

    expect(vcVerifiedCount($nc))->toBe(1);
});
