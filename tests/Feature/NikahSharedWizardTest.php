<?php

use App\Models\NikahProfile;
use App\Models\User;
use App\Support\NikahOptions;
use Spatie\Permission\Models\Role;

// Owner, 12 Dec 2026: one wizard, same steps and fields on the website, the
// admin wizard and both apps. Khula, required partner preferences with Any,
// guardian relation required, no polygamy/ethnicity, gender from the account.

function wizardUser(array $attrs = []): User
{
    return User::factory()->create(array_merge(['is_active' => true, 'email_verified_at' => now(), 'gender' => 'female'], $attrs));
}

function websiteWizardData(): array
{
    return [
        'basic' => ['date_of_birth' => now()->subYears(26)->toDateString(), 'height' => "5'4\"", 'marital_status' => 'khula',
            'has_children' => '0', 'living_situation' => 'with_mother', 'country' => 'Pakistan', 'state' => 'Punjab', 'city' => 'Lahore'],
        'deen' => ['sect' => 'Sunni', 'education' => 'Other', 'education_other' => 'Dars-e-Nizami', 'profession' => 'Teacher'],
        'family' => ['guardian_name' => 'Irfan Ali', 'guardian_contact' => '03001234567', 'guardian_relation' => 'Father'],
        'about' => ['expectations' => 'Practising and kind', 'pref_min_age' => 26, 'pref_max_age' => 35,
            'pref_sect' => ['Sunni', 'Deobandi'], 'pref_marital_status' => ['Any'], 'pref_education' => 'Any'],
        'verification' => ['visibility' => 'members_only'],
    ];
}

test('the website wizard runs basic, deen, family, about, verification and saves the new fields', function () {
    $u = wizardUser();
    foreach (websiteWizardData() as $step => $fields) {
        $this->actingAs($u)->post(route('nikah.create.step.save', $step), $fields)->assertSessionHasNoErrors();
    }
    $this->actingAs($u)->post(route('nikah.create.finalize'))->assertRedirect(route('nikah.payment'));

    $p = NikahProfile::where('user_id', $u->id)->firstOrFail();
    expect($p->marital_status)->toBe('khula')
        ->and($p->education)->toBe('Dars-e-Nizami')
        ->and($p->guardian_relation)->toBe('Father')
        ->and($p->pref_sect)->toBe('Sunni,Deobandi')
        ->and($p->pref_marital_status)->toBe(NikahOptions::ANY)
        ->and($u->fresh()->gender)->toBe('female');
});

test('the website wizard steps come in the shared order', function () {
    $u = wizardUser();
    $this->actingAs($u)->post(route('nikah.create.step.save', 'basic'), websiteWizardData()['basic'])
        ->assertRedirect(route('nikah.create.step', 'deen'));
    $this->actingAs($u)->post(route('nikah.create.step.save', 'deen'), websiteWizardData()['deen'])
        ->assertRedirect(route('nikah.create.step', 'family'));
    $this->actingAs($u)->post(route('nikah.create.step.save', 'family'), websiteWizardData()['family'])
        ->assertRedirect(route('nikah.create.step', 'about'));
});

test('the website wizard does not ask gender again when the account has it', function () {
    $u = wizardUser(['gender' => 'male']);
    $this->actingAs($u)->get(route('nikah.create.step', 'basic'))->assertOk()
        ->assertDontSee('name="gender"', false)
        ->assertDontSee('polygam', false);
    $this->actingAs($u)->get(route('nikah.create.step', 'family'))->assertOk()
        ->assertDontSee('name="ethnicity"', false);
});

test('the website wizard asks gender when the account has none', function () {
    $u = wizardUser(['gender' => null]);
    $this->actingAs($u)->get(route('nikah.create.step', 'basic'))->assertOk()->assertSee('name="gender"', false);
    $this->actingAs($u)->post(route('nikah.create.step.save', 'basic'), websiteWizardData()['basic'])->assertSessionHasErrors('gender');
});

test('partner age, sect, marital status and guardian relation are required on the website', function () {
    $u = wizardUser();
    $this->actingAs($u)->post(route('nikah.create.step.save', 'about'), ['expectations' => 'x'])
        ->assertSessionHasErrors(['pref_min_age', 'pref_max_age', 'pref_sect', 'pref_marital_status']);
    $this->actingAs($u)->post(route('nikah.create.step.save', 'family'), ['guardian_name' => 'A', 'guardian_contact' => '0300'])
        ->assertSessionHasErrors('guardian_relation');
});

test('the app can start a profile without the guardian and the new build gets strict rules', function () {
    $u = wizardUser();
    $new = ['X-App-Build' => '67'];

    $this->actingAs($u->fresh(), 'sanctum')->withHeaders($new)->postJson('/api/v1/nikah/profile', [
        'date_of_birth' => now()->subYears(30)->toDateString(), 'city' => 'Multan', 'state' => 'Punjab', 'country' => 'Pakistan',
        'height' => "5'9\"", 'marital_status' => 'khula', 'has_children' => false, 'living_situation' => 'alone',
    ])->assertCreated()->assertJsonPath('profile.marital_status', 'khula')
        ->assertJsonPath('profile.height_label', '5 ft 9 in');

    $this->actingAs($u->fresh(), 'sanctum')->withHeaders($new)->postJson('/api/v1/nikah/profile', [
        'expectations' => 'x', 'pref_min_age' => null, 'pref_max_age' => null, 'pref_sect' => [], 'pref_marital_status' => [],
    ])->assertStatus(422)->assertJsonValidationErrors(['pref_min_age', 'pref_max_age', 'pref_sect', 'pref_marital_status']);

    $this->actingAs($u->fresh(), 'sanctum')->withHeaders($new)->postJson('/api/v1/nikah/profile', [
        'expectations' => 'x', 'pref_min_age' => 28, 'pref_max_age' => 36,
        'pref_sect' => ['Any'], 'pref_marital_status' => ['never_married', 'khula'],
    ])->assertOk()
        ->assertJsonPath('profile.pref_sect_any', true)
        ->assertJsonPath('profile.pref_marital_status_list', ['never_married', 'khula']);
});

test('an old app build sees khula as divorced and keeps its loose rules', function () {
    $u = wizardUser();
    NikahProfile::create(['user_id' => $u->id, 'date_of_birth' => now()->subYears(30), 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03001112233',
        'marital_status' => 'khula', 'pref_marital_status' => 'khula,widowed', 'public_token' => 'tok-old-build']);

    $this->actingAs($u, 'sanctum')->withHeaders(['X-App-Build' => '66'])->getJson('/api/v1/nikah/profile')->assertOk()
        ->assertJsonPath('profile.marital_status', 'divorced')
        ->assertJsonPath('profile.pref_marital_status', null)
        ->assertJsonMissingPath('profile.height_label');

    $this->actingAs($u, 'sanctum')->withHeaders(['X-App-Build' => '66'])->postJson('/api/v1/nikah/profile', [
        'pref_sect' => '', 'pref_marital_status' => null, 'guardian_relation' => null,
    ])->assertOk();
});

test('matching reads several preferred values and treats Any as no preference', function () {
    $viewer = new NikahProfile(['pref_sect' => 'Sunni,Deobandi', 'pref_marital_status' => 'Any']);
    $deobandi = new NikahProfile(['sect' => 'Deobandi', 'marital_status' => 'khula']);
    $shia = new NikahProfile(['sect' => 'Shia']);

    $labels = fn ($candidate) => collect($candidate->matchBreakdownWith($viewer)['criteria'])->pluck('matched', 'label');

    expect($labels($deobandi)->get('Sect (Sunni, Deobandi)'))->toBeTrue()
        ->and($labels($shia)->get('Sect (Sunni, Deobandi)'))->toBeFalse()
        ->and($labels($deobandi)->has('Marital status'))->toBeFalse();
});

test('height shows as feet and inches', function () {
    expect(NikahOptions::heightLabel("5'9\""))->toBe('5 ft 9 in')
        ->and(NikahOptions::heightLabel('6 ft 2 in'))->toBe('6 ft 2 in');
    app()->setLocale('ur');
    expect(NikahOptions::heightLabel("5'9\""))->toBe('5 فٹ 9 انچ');
});

test('the admin walk-in wizard uses the same steps and saves the new fields', function () {
    $admin = wizardUser(['gender' => 'male']);
    $admin->assignRole(Role::findOrCreate('admin'));
    $data = websiteWizardData();

    $this->actingAs($admin)->post(route('admin.nikah.profiles.create.step.save', 'account'), ['name' => 'Ayesha', 'identifier' => '03214567890', 'gender' => 'female'])
        ->assertRedirect(route('admin.nikah.profiles.create.step', 'basic'));
    $this->actingAs($admin)->post(route('admin.nikah.profiles.create.step.save', 'basic'), $data['basic'])
        ->assertRedirect(route('admin.nikah.profiles.create.step', 'deen'));
    $this->actingAs($admin)->post(route('admin.nikah.profiles.create.step.save', 'deen'), $data['deen'])
        ->assertRedirect(route('admin.nikah.profiles.create.step', 'family'));
    $this->actingAs($admin)->post(route('admin.nikah.profiles.create.step.save', 'family'), $data['family'])
        ->assertRedirect(route('admin.nikah.profiles.create.step', 'about'));
    $this->actingAs($admin)->post(route('admin.nikah.profiles.create.step.save', 'about'), $data['about'] + ['visibility' => 'members_only'])
        ->assertSessionHasNoErrors();

    foreach (['basic', 'deen', 'family', 'about'] as $step) {
        $this->actingAs($admin)->get(route('admin.nikah.profiles.create.step', $step))->assertOk()
            ->assertDontSee('polygam', false)->assertDontSee('name="ethnicity"', false);
    }
    $this->actingAs($admin)->post(route('admin.nikah.profiles.create.step.save', 'payment'), [])->assertSessionHasNoErrors();
    $this->actingAs($admin)->get(route('admin.nikah.profiles.create.review'))->assertOk()
        ->assertSee('Khula')->assertSee('Dars-e-Nizami')->assertSee('Sunni, Deobandi');
});

test('the member edit page shows the shared sections and saves list preferences', function () {
    $u = wizardUser();
    NikahProfile::create(['user_id' => $u->id, 'date_of_birth' => now()->subYears(27), 'city' => 'Lahore', 'state' => 'Punjab', 'country' => 'Pakistan',
        'guardian_name' => 'G', 'guardian_contact' => '03001112233', 'marital_status' => 'never_married', 'height' => "5'4\"",
        'sect' => 'Sunni', 'education' => "Bachelor's", 'profession' => 'Doctor', 'expectations' => 'x', 'visibility' => 'members_only', 'public_token' => 'tok-edit']);

    $this->actingAs($u)->get(route('nikah.edit'))->assertOk()
        ->assertSeeInOrder(['1. ', '2. ', '3. ', '4. ', '5. '])
        ->assertSee('5 ft 4 in')
        ->assertDontSee('name="open_to_polygamy"', false)
        ->assertDontSee('name="ethnicity"', false)
        ->assertDontSee('name="gender"', false);

    $this->actingAs($u)->put(route('nikah.update'), [
        'date_of_birth' => now()->subYears(27)->toDateString(), 'height' => "5'4\"", 'marital_status' => 'never_married',
        'country' => 'Pakistan', 'state' => 'Punjab', 'city' => 'Lahore', 'sect' => 'Sunni', 'education' => 'N/A', 'profession' => 'Doctor',
        'guardian_name' => 'G', 'guardian_contact' => '03001112233', 'guardian_relation' => 'Mother', 'expectations' => 'x',
        'pref_min_age' => 27, 'pref_max_age' => 34, 'pref_sect' => ['Any'], 'pref_marital_status' => ['never_married', 'khula'], 'pref_education' => "Bachelor's",
        'visibility' => 'members_only',
    ])->assertSessionHasNoErrors();

    $p = $u->fresh()->nikahProfile;
    expect($p->education)->toBe('N/A')->and($p->pref_sect)->toBe('Any')->and($p->pref_marital_status)->toBe('never_married,khula');
});

test('the staff edit page uses the same sections and keeps gender editable', function () {
    $admin = wizardUser(['gender' => 'male']);
    $admin->assignRole(Role::findOrCreate('admin'));
    $client = wizardUser();
    $p = NikahProfile::create(['user_id' => $client->id, 'date_of_birth' => now()->subYears(27), 'city' => 'Lahore', 'state' => 'Punjab', 'country' => 'Pakistan',
        'guardian_name' => 'G', 'guardian_contact' => '03001112233', 'marital_status' => 'khula', 'height' => "5'4\"",
        'sect' => 'Sunni', 'education' => "Bachelor's", 'profession' => 'Doctor', 'expectations' => 'x', 'visibility' => 'members_only', 'public_token' => 'tok-staff',
        'pref_sect' => 'Sunni,Shia']);

    $this->actingAs($admin)->get(route('admin.nikah.edit', $p))->assertOk()
        ->assertSeeInOrder(['1. ', '2. ', '3. ', '4. ', '5. '])
        ->assertSee('name="gender"', false)
        ->assertDontSee('name="open_to_polygamy"', false)
        ->assertDontSee('name="ethnicity"', false);
});

test('profile pages show khula, height in feet and inches and list preferences', function () {
    $u = wizardUser();
    $p = NikahProfile::create(['user_id' => $u->id, 'date_of_birth' => now()->subYears(29), 'city' => 'Multan', 'state' => 'Punjab', 'country' => 'Pakistan',
        'guardian_name' => 'G', 'guardian_contact' => '03001112233', 'guardian_relation' => 'Father', 'marital_status' => 'khula', 'height' => "5'9\"",
        'sect' => 'Sunni', 'education' => 'N/A', 'profession' => 'Tailor', 'expectations' => 'x', 'visibility' => 'public', 'public_token' => 'tok-show',
        'pref_min_age' => 28, 'pref_max_age' => 38, 'pref_sect' => 'Any', 'pref_marital_status' => 'never_married,khula',
        'verification_status' => 'verified', 'payment_status' => 'confirmed', 'is_active' => true]);

    $this->actingAs($u)->get(route('nikah.show'))->assertOk()
        ->assertSee('Khula')->assertSee('5 ft 9 in')->assertDontSee('Polygamy');
    $this->get(route('nikah.public-view', $p->public_token))->assertOk()
        ->assertSee('Khula')->assertSee('5 ft 9 in');
});
