<?php

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

// Owner, 29 Dec 2026: a CR/NC made a profile on the website wizard with the
// verification receipt, and the admin didn't see it in Nikah Payments.

test('a receipt uploaded in the counselor website wizard reaches Admin > Nikah Payments', function () {
    Storage::fake('private');
    config(['services.nikah.nc_collects_verification_fee' => true]);
    Role::findOrCreate('member');
    Role::findOrCreate('admin');

    $nc = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'name' => 'Counselor']);
    $nc->assignRole(Role::findOrCreate('matchmaker'));
    $lead = Lead::create(['name' => 'Ayesha', 'phone' => '03214567890', 'gender' => 'female', 'source' => 'manual', 'status' => 'new', 'assigned_to' => $nc->id, 'created_by' => $nc->id]);

    $this->actingAs($nc)->post(route('matchmaker.clients.convert', $lead))->assertRedirect();
    $this->actingAs($nc)->post(route('matchmaker.nikah.profiles.create.step.save', 'account'), ['name' => 'Ayesha', 'identifier' => '03214567890', 'gender' => 'female'])->assertSessionHasNoErrors();

    $steps = [
        'basic' => ['date_of_birth' => now()->subYears(26)->toDateString(), 'height' => "5'4\"", 'marital_status' => 'never_married',
            'has_children' => '0', 'living_situation' => 'with_mother', 'country' => 'Pakistan', 'state' => 'Punjab', 'city' => 'Lahore'],
        'deen' => ['sect' => 'Sunni', 'education' => "Bachelor's", 'profession' => 'Teacher'],
        'family' => ['guardian_name' => 'Irfan Ali', 'guardian_contact' => '03001234567', 'guardian_relation' => 'Father'],
        'about' => ['expectations' => 'Practising and kind', 'pref_min_age' => 26, 'pref_max_age' => 35,
            'pref_sect' => ['Any'], 'pref_marital_status' => ['Any'], 'pref_education' => 'Any', 'visibility' => 'members_only'],
        'payment' => ['payment_method' => 'jazzcash', 'payment_reference' => 'TID123456', 'payment_screenshot' => UploadedFile::fake()->image('receipt.jpg')],
    ];
    foreach ($steps as $step => $fields) {
        $this->actingAs($nc)->post(route('matchmaker.nikah.profiles.create.step.save', $step), $fields)->assertSessionHasNoErrors();
    }
    $this->actingAs($nc)->get(route('matchmaker.nikah.profiles.create.review'))->assertOk();
    $this->actingAs($nc)->post(route('matchmaker.nikah.profiles.create.finalize'))->assertSessionHasNoErrors()->assertRedirect();

    $profile = NikahProfile::whereHas('user', fn ($q) => $q->where('phone', 'like', '%3214567890'))->firstOrFail();
    expect($profile->payment_status)->toBe('submitted')
        ->and($profile->payment_reference)->toBe('TID123456');

    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin)->get(route('admin.nikah.payments'))->assertOk()->assertSee('TID123456');
});

test('the wizard payment step refuses a method or TID without the receipt photo', function () {
    config(['services.nikah.nc_collects_verification_fee' => true]);
    $nc = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $nc->assignRole(Role::findOrCreate('matchmaker'));

    $this->actingAs($nc)->post(route('matchmaker.nikah.profiles.create.step.save', 'payment'), ['payment_method' => 'jazzcash', 'payment_reference' => 'TID9'])
        ->assertSessionHasErrors('payment_screenshot');
    $this->actingAs($nc)->post(route('matchmaker.nikah.profiles.create.step.save', 'payment'), [])
        ->assertSessionHasNoErrors();
});
