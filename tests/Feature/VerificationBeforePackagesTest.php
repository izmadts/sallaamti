<?php

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use Database\Seeders\NikahPackageSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;

// Owner, 1 Jan 2027: once a Nikah Counselor had the lead, the client's payment
// page showed the Rs 5,000 / 12,000 packages while the counselor was asking
// for the verification fee. Until verification is confirmed: only the fee.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(NikahPackageSeeder::class);
});

function clientWithCounselor(string $paymentStatus): array
{
    $nc = User::factory()->create(['name' => 'Counselor Sana', 'is_active' => true, 'email_verified_at' => now()]);
    $nc->assignRole('matchmaker');

    $member = User::factory()->create(['phone' => '03009990201', 'gender' => 'male', 'is_active' => true, 'email_verified_at' => now()]);
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03009990202']);
    $profile->forceFill(['verification_status' => 'pending', 'payment_status' => $paymentStatus])->save();

    Lead::create(['name' => 'Client', 'phone' => '03009990201', 'source' => 'facebook', 'status' => 'new', 'assigned_to' => $nc->id, 'nikah_profile_id' => $profile->id]);

    return [$member->fresh(), $profile->fresh()];
}

it('shows only the verification fee, with the counselor, to an unverified client', function () {
    [$member] = clientWithCounselor('unpaid');

    $this->actingAs($member, 'web')->get('/nikah/payment')
        ->assertOk()
        ->assertSee('Counselor Sana')
        ->assertSee('Verification Fee Payment')
        ->assertDontSee('5,000')
        ->assertDontSee('12,000');
});

it('shows the packages once the client is verified', function () {
    [$member] = clientWithCounselor('confirmed');

    $this->actingAs($member, 'web')->get('/nikah/payment')
        ->assertOk()
        ->assertSee('5,000')
        ->assertSee('12,000');
});

it('gives old app builds no packages before verification', function () {
    [$member, $profile] = clientWithCounselor('unpaid');
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/nikah/lead-packages')->assertOk()->assertJsonCount(0, 'packages');

    $profile->forceFill(['payment_status' => 'confirmed'])->save();
    expect(count($this->getJson('/api/v1/nikah/lead-packages')->json('packages')))->toBeGreaterThan(0);
});
