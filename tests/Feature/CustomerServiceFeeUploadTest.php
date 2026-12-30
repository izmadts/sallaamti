<?php

use App\Models\CommissionLedgerEntry;
use App\Models\CommissionRule;
use App\Models\Lead;
use App\Models\MatchmakerApplication;
use App\Models\NikahProfile;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

// Owner, 20 Dec 2026: customer service (CSR) works in the NC app, uploads a
// client's verification-fee receipt, admin confirms it and the CSR earns the
// verified-profile commission. CSRs show in the member app's counselor list.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    PermissionCatalog::ensureSeeded();
    CommissionRule::ensureSeeded();
    Storage::fake('private');
});

function csrUser(string $name = 'Ayesha CSR'): User
{
    $role = Role::firstOrCreate(['name' => 'Csr', 'guard_name' => 'web']);
    $role->givePermissionTo('verification-fee.manage');
    $user = User::factory()->create(['name' => $name, 'is_active' => true, 'email_verified_at' => now(), 'gender' => 'female', 'city' => 'Lahore']);
    $user->assignRole('matchmaker');
    $user->assignRole($role);

    return $user;
}

function plainNc(): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->assignRole('matchmaker');

    return $user;
}

function feeClient(User $assignedTo): Lead
{
    $member = User::factory()->create(['gender' => 'male']);
    $profile = NikahProfile::create(['user_id' => $member->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);
    $profile->forceFill(['verification_status' => 'pending', 'payment_status' => 'unpaid'])->save();

    return Lead::create(['name' => 'Client', 'assigned_to' => $assignedTo->id, 'nikah_profile_id' => $profile->id]);
}

function receipt(string $name = 'r.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, 300, 500);
}

test('a CSR uploads the receipt, admin confirms and the CSR earns the commission', function () {
    $csr = csrUser();
    $lead = feeClient($csr);
    expect($lead->nikahProfile->applicableVerificationFee())->toBeGreaterThan(0);

    $this->actingAs($csr, 'sanctum')->getJson('/api/v1/auth/me')->assertJsonPath('user.can_collect_verification_fee', true);

    // Owner, 30 Dec 2026: the receipt is enough, the transaction ID is optional;
    // the receipt itself is still required.
    $this->actingAs($csr, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [
        'payment_method' => 'jazzcash',
    ])->assertJsonValidationErrors('payment_screenshot')->assertJsonMissingValidationErrors('payment_reference');

    $this->actingAs($csr, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [
        'payment_method' => 'jazzcash', 'payment_screenshot' => receipt(),
    ])->assertOk();

    $profile = $lead->nikahProfile->fresh();
    expect($profile->payment_status)->toBe('submitted')
        ->and($profile->payment_submitted_by)->toBe($csr->id)
        ->and($profile->payment_screenshot_hash)->not->toBeNull();

    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $this->actingAs($admin)->get(route('admin.nikah.payments'))->assertOk()->assertSee('Uploaded by Ayesha CSR (Customer Service)');
    $this->actingAs($admin)->post(route('admin.nikah.payments.confirm', $profile))->assertRedirect();

    $entry = CommissionLedgerEntry::where('source_id', $profile->id)->where('rule_type', 'verified_profile')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->matchmaker_id)->toBe($csr->id)
        ->and((float) $entry->commission_amount)->toBe(200.0)
        ->and($entry->status)->toBe('pending');
});

test('a plain counselor can upload too, but an unassigned CSR cannot, nor replace a member receipt', function () {
    // Owner, 24 Dec 2026: every CR task is allowed to Nikah Counselors.
    $nc = plainNc();
    $lead = feeClient($nc);
    $this->actingAs($nc, 'sanctum')->getJson('/api/v1/auth/me')->assertJsonPath('user.can_collect_verification_fee', true);
    $this->actingAs($nc, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [
        'payment_method' => 'cash', 'payment_screenshot' => receipt(),
    ])->assertSuccessful();
    $lead->nikahProfile->forceFill(['payment_status' => 'pending', 'payment_submitted_by' => null])->save();

    // Another CSR's client.
    $csr = csrUser();
    $this->actingAs($csr, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [
        'payment_method' => 'cash', 'payment_screenshot' => receipt(),
    ])->assertForbidden();

    // The member already uploaded their own receipt.
    $mine = feeClient($csr);
    $mine->nikahProfile->forceFill(['payment_status' => 'submitted', 'payment_submitted_by' => null])->save();
    $this->actingAs($csr, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$mine->id}/profile/payment", [
        'payment_method' => 'cash', 'payment_screenshot' => receipt(),
    ])->assertStatus(422);
});

test('the same transaction ID on two profiles is flagged and skipped by bulk confirm', function () {
    $csr = csrUser();
    $a = feeClient($csr);
    $b = feeClient($csr);
    foreach ([$a, $b] as $lead) {
        $this->actingAs($csr, 'sanctum')->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [
            'payment_method' => 'jazzcash', 'payment_reference' => 'SAME-TID', 'payment_screenshot' => receipt(),
        ])->assertOk();
    }

    $pa = $a->nikahProfile->fresh();
    expect($pa->duplicatePaymentProfiles()->pluck('id')->all())->toBe([$b->nikah_profile_id]);

    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $this->actingAs($admin)->get(route('admin.nikah.payments'))->assertSee('Same receipt or transaction ID');
    $this->actingAs($admin)->post(route('admin.nikah.payments.bulk-confirm'), ['profile_ids' => [$a->nikah_profile_id, $b->nikah_profile_id]])
        ->assertSessionHas('warning');
    expect($pa->fresh()->payment_status)->toBe('submitted');
});

test('the member app counselor list shows CSRs with a customer service tag, admins are not CSRs', function () {
    $csr = csrUser('Sana CSR');
    $nc = plainNc();
    MatchmakerApplication::create([
        'user_id' => $nc->id, 'full_name' => 'NC', 'guardian_name' => 'G', 'mobile_number' => '03000000001', 'gender' => 'female',
        'age' => 30, 'marital_status' => 'married', 'qualification' => 'bachelors', 'selfie_photo' => 'test/selfie.jpg',
        'status' => 'certified', 'level' => 'nikah_counselor',
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $member = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $list = collect($this->actingAs($member, 'sanctum')->getJson('/api/v1/nikah/counselors')->assertOk()->json('counselors'));

    expect($list->firstWhere('id', $csr->id)['is_customer_service'])->toBeTrue()
        ->and($list->first()['id'])->toBe($csr->id)
        ->and($list->pluck('id'))->not->toContain($admin->id);

    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/auth/me')->assertJsonPath('user.can_collect_verification_fee', false);
});
