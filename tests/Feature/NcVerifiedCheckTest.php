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

it('joins the office lead when a member who made their profile without a phone adds the phone later', function () {
    $nc = vcUser('matchmaker', '03009990103');
    $office = Lead::create(['name' => 'Client', 'phone' => '03009990303', 'city' => 'Lahore', 'gender' => 'male', 'source' => 'facebook', 'status' => 'new', 'interest' => 'nikah', 'assigned_to' => $nc->id, 'created_by' => $nc->id]);

    $member = User::create(['name' => 'No Phone Member', 'email' => 'nophone@example.test', 'password' => Hash::make('Test-Pass-123')]);
    $member->forceFill(['is_active' => true])->save();
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03009990999']);

    $auto = Lead::where('nikah_profile_id', $profile->id)->first();
    expect($auto)->not->toBeNull()->and($auto->origin)->toBe(Lead::SELF_PROFILE_ORIGIN)->and($auto->phone)->toBeNull();

    $member->update(['phone' => '03009990303']);

    expect(Lead::find($auto->id))->toBeNull()
        ->and($office->fresh()->nikah_profile_id)->toBe($profile->id)
        ->and(Lead::where('nikah_profile_id', $profile->id)->count())->toBe(1);

    $profile->forceFill(['payment_status' => 'confirmed'])->save();
    ProfileVerification::approve($profile->fresh());
    expect(vcVerifiedCount($nc))->toBe(1);
});

it('leads:link-profiles joins such leads that already exist', function () {
    $nc = vcUser('matchmaker', '03009990104');
    $member = User::create(['name' => 'Late Phone', 'email' => 'latephone@example.test', 'password' => Hash::make('Test-Pass-123')]);
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03009990999']);
    $auto = Lead::where('nikah_profile_id', $profile->id)->first();
    // Phone added without the hook (as on live before this fix), then the office lead.
    User::whereKey($member->id)->update(['phone' => '03009990304']);
    $office = Lead::create(['name' => 'Client', 'phone' => '03009990304', 'city' => 'Lahore', 'gender' => 'male', 'source' => 'facebook', 'status' => 'new', 'interest' => 'nikah', 'assigned_to' => $nc->id, 'created_by' => $nc->id]);
    expect(Lead::find($auto->id))->not->toBeNull();

    $this->artisan('leads:link-profiles --dry-run')->expectsOutputToContain("Own-profile lead #{$auto->id} removed")->assertSuccessful();
    expect(Lead::find($auto->id))->not->toBeNull();

    $this->artisan('leads:link-profiles')->assertSuccessful();
    expect(Lead::find($auto->id))->toBeNull()
        ->and($office->fresh()->nikah_profile_id)->toBe($profile->id);
});

it('leads:merge joins a duplicate with another number and counts the verified profile for the kept lead', function () {
    $nc = vcUser('matchmaker', '03009990105');
    vcUser('admin', '03009990106');
    $office = Lead::create(['name' => 'Client', 'phone' => '03009990305', 'city' => 'Lahore', 'gender' => 'male', 'source' => 'facebook', 'status' => 'contacted', 'interest' => 'nikah', 'assigned_to' => $nc->id, 'created_by' => $nc->id]);

    // Same client, account with another number: own-profile lead, verified.
    $member = vcUser('member', '03009990405');
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03009990999']);
    $profile->forceFill(['payment_status' => 'confirmed'])->save();
    ProfileVerification::approve($profile->fresh());
    $auto = Lead::where('nikah_profile_id', $profile->id)->first();
    expect(vcVerifiedCount($nc))->toBe(0);

    $this->artisan("leads:merge {$office->id} {$auto->id} --dry-run")->expectsOutputToContain('Dry run')->assertSuccessful();
    expect($office->fresh()->nikah_profile_id)->toBeNull();

    $this->artisan("leads:merge {$office->id} {$auto->id}")->expectsOutputToContain("Merged #{$auto->id} into #{$office->id}")->assertSuccessful();

    expect($office->fresh()->nikah_profile_id)->toBe($profile->id)
        ->and($office->fresh()->status)->toBe('verified')
        ->and($auto->fresh()->status)->toBe('closed')
        ->and(vcVerifiedCount($nc))->toBe(1);
});
