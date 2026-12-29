<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 29 Dec 2026: a CR / NC making a Nikah profile for a client who had
// already signed up (e.g. with Google) got "This email or phone number is
// already registered to another account". The client's own account is now
// used; any other account that has the number is shown in the error.
class WizardExistingAccountTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function user(?string $phone, ?string $email = null, string $name = 'Client'): User
    {
        self::$seq++;
        $user = User::create(['name' => $name, 'email' => $email ?? 'u' . self::$seq . '@example.test', 'phone' => $phone, 'password' => Hash::make('Test-Pass-123')]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();

        return $user;
    }

    private function nc(): User
    {
        $nc = $this->user('03000000001', 'nc@example.test', 'Counselor');
        $nc->assignRole('matchmaker');

        return $nc;
    }

    private function lead(User $nc, string $phone): Lead
    {
        return Lead::create(['name' => 'Younas', 'phone' => $phone, 'source' => 'manual', 'status' => 'new', 'assigned_to' => $nc->id, 'created_by' => $nc->id]);
    }

    public function test_web_wizard_makes_the_profile_on_the_clients_own_account(): void
    {
        $nc = $this->nc();
        $client = $this->user('03006651217', 'younas@example.test', 'Ch Younas');
        $lead = $this->lead($nc, '0300-6651217');

        $this->actingAs($nc)->post(route('matchmaker.clients.convert', $lead))
            ->assertRedirect(route('matchmaker.nikah.profiles.create.step', 'account'));
        $this->assertSame($client->id, session('wizard.admin_nikah_profile.existing_user_id'));

        // The account step no longer says "already registered".
        $this->actingAs($nc)->post(route('matchmaker.nikah.profiles.create.step.save', 'account'), [
            'name' => 'Ch Younas', 'identifier' => 'younas@example.test', 'gender' => 'male',
        ])->assertSessionHasNoErrors()->assertRedirect(route('matchmaker.nikah.profiles.create.step', 'basic'));
    }

    public function test_web_account_step_uses_the_account_when_the_session_has_none_yet(): void
    {
        $nc = $this->nc();
        $client = $this->user('03006651217', null, 'Ch Younas');
        $lead = $this->lead($nc, '03006651217');

        // A wizard opened for the lead before this fix (no existing_user_id).
        $this->actingAs($nc)->withSession(['wizard' => ['admin_nikah_profile' => ['lead_id' => $lead->id]]])
            ->post(route('matchmaker.nikah.profiles.create.step.save', 'account'), [
                'name' => 'Ch Younas', 'identifier' => '03006651217', 'gender' => 'male',
            ])->assertSessionHasNoErrors()->assertRedirect(route('matchmaker.nikah.profiles.create.step', 'basic'));
        $this->assertSame($client->id, session('wizard.admin_nikah_profile.existing_user_id'));
    }

    public function test_web_convert_links_the_profile_the_account_already_has(): void
    {
        $nc = $this->nc();
        $client = $this->user('03006651217', null, 'Ch Younas');
        $profile = NikahProfile::withoutEvents(fn () => NikahProfile::create(['user_id' => $client->id, 'age' => 28, 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03001234567'])); // made before own-profile leads
        $lead = $this->lead($nc, '03006651217');

        $this->actingAs($nc)->post(route('matchmaker.clients.convert', $lead))
            ->assertRedirect(route('matchmaker.clients.show', $lead));
        $this->assertSame($profile->id, (int) $lead->fresh()->nikah_profile_id);
    }

    public function test_web_wizard_shows_which_other_account_has_the_number(): void
    {
        $nc = $this->nc();
        $other = $this->user('03111111111', null, 'Someone Else');
        $profile = NikahProfile::create(['user_id' => $other->id, 'age' => 30, 'city' => 'Multan', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);
        $lead = $this->lead($nc, '03451234567');

        $this->actingAs($nc)->withSession(['wizard' => ['admin_nikah_profile' => ['lead_id' => $lead->id]]])
            ->post(route('matchmaker.nikah.profiles.create.step.save', 'account'), [
                'name' => 'Younas', 'identifier' => '0311-1111111', 'gender' => 'male',
            ])->assertSessionHasErrors('identifier')->assertSessionHas('duplicate_account');

        $error = session('errors')->first('identifier');
        $this->assertStringContainsString('Someone Else', $error);
        $this->assertStringContainsString('#' . $profile->id, $error);
        $this->assertSame(route('matchmaker.nikah.show', $profile), session('duplicate_account')['profile_url']);
    }

    public function test_app_wizard_uses_the_clients_own_account(): void
    {
        $nc = $this->nc();
        $client = $this->user('03006651217', null, 'Ch Younas');
        $lead = $this->lead($nc, '+92 300 6651217');
        $base = ['gender' => 'male', 'date_of_birth' => now()->subYears(28)->toDateString(), 'city' => 'Lahore'];

        $response = $this->actingAs($nc, 'sanctum')
            ->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile", $base + ['identifier' => '03006651217']);
        $response->assertSuccessful();
        $this->assertNull($response->json('credentials'));
        $this->assertSame($client->id, (int) $lead->fresh()->nikahProfile->user_id);
        $this->assertSame(2, User::count()); // NC + client: no new account
    }

    public function test_app_wizard_links_an_existing_profile_and_names_other_accounts(): void
    {
        $nc = $this->nc();
        $client = $this->user('03006651217', null, 'Ch Younas');
        $profile = NikahProfile::withoutEvents(fn () => NikahProfile::create(['user_id' => $client->id, 'age' => 28, 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03001234567'])); // made before own-profile leads
        $lead = $this->lead($nc, '03006651217');
        $base = ['gender' => 'male', 'date_of_birth' => now()->subYears(28)->toDateString(), 'city' => 'Lahore'];

        $this->actingAs($nc, 'sanctum')
            ->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile", $base + ['identifier' => '03006651217'])
            ->assertOk()->assertJsonPath('linked_existing', true);
        $this->assertSame($profile->id, (int) $lead->fresh()->nikah_profile_id);

        // Another lead, a number that belongs to someone else: the error names them.
        $this->user('03111111111', null, 'Someone Else');
        $lead2 = $this->lead($nc, '03451234567');
        $res = $this->actingAs($nc, 'sanctum')
            ->postJson("/api/v1/matchmaker/clients/{$lead2->id}/profile", $base + ['identifier' => '03111111111'])
            ->assertStatus(422);
        $this->assertStringContainsString('Someone Else', $res->json('errors.identifier.0'));
    }
}
