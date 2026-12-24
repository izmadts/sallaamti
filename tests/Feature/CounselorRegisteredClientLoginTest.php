<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use App\Support\LoginLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 24 Dec 2026: a client a Nikah Counselor registered typed the right
// phone + password in the app and got "credentials do not match".
class CounselorRegisteredClientLoginTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function makeUser(?string $phone, ?string $email = null, string $password = 'Test-Pass-123'): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'Client ' . self::$seq,
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make($password),
        ]);
        $user->forceFill(['is_active' => true])->save();

        return $user;
    }

    private function apiLogin(string $login, string $password = 'Test-Pass-123')
    {
        return $this->postJson('/api/v1/auth/login', ['login' => $login, 'password' => $password]);
    }

    public function test_phone_variants(): void
    {
        $this->assertSame(['03451234567', '923451234567', '3451234567'], LoginLookup::phoneVariants('+92 345-1234567'));
        $this->assertSame('03451234567', LoginLookup::normalizePhone('0092 345 1234567'));
        $this->assertSame('03451234567', LoginLookup::normalizePhone('3451234567'));
        $this->assertSame([], LoginLookup::phoneVariants('  '));
    }

    public function test_app_login_matches_the_phone_however_it_was_saved(): void
    {
        foreach (['+92 345 1234567', '0345-1234567', '923451234567'] as $stored) {
            $user = $this->makeUser($stored);

            $this->apiLogin('03451234567')->assertOk()->assertJsonPath('user.id', $user->id);
            $this->apiLogin('03451234567', 'wrong-password')->assertStatus(422);

            $user->delete();
        }
    }

    public function test_email_account_logs_in_with_the_lead_phone(): void
    {
        $user = $this->makeUser(null, 'client@example.test');
        $profile = NikahProfile::create(['user_id' => $user->id, 'age' => 27, 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);
        Lead::create(['name' => $user->name, 'phone' => '0345 1234567', 'email' => 'client@example.test', 'source' => 'manual', 'status' => 'pending_payment', 'nikah_profile_id' => $profile->id]);

        $this->apiLogin('03451234567')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->apiLogin('03451234567', 'wrong-password')->assertStatus(422);

        // Website login too.
        $this->post('/login', ['email' => '03451234567', 'password' => 'Test-Pass-123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_on_the_lead_phone_still_fails(): void
    {
        $this->makeUser('03451234567', null, 'someone-else');
        $this->apiLogin('03451234567')->assertStatus(422);
        $this->assertGuest();
    }

    public function test_counselor_walk_in_saves_one_phone_shape_and_blocks_duplicates(): void
    {
        $counselor = $this->makeUser('03000000001', 'nc@example.test');
        $counselor->forceFill(['email_verified_at' => now()])->save();
        $counselor->assignRole('matchmaker');
        $this->makeUser('03111111111');
        $lead = Lead::create(['name' => 'Walk In', 'phone' => '+92 345 1234567', 'source' => 'manual', 'status' => 'new', 'assigned_to' => $counselor->id, 'created_by' => $counselor->id]);

        $base = ['gender' => 'male', 'date_of_birth' => now()->subYears(28)->toDateString(), 'city' => 'Lahore'];

        // Same number as an existing account, typed differently: refused.
        $this->actingAs($counselor, 'sanctum')
            ->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile", $base + ['identifier' => '+92 311 1111111'])
            ->assertStatus(422)->assertJsonValidationErrors('identifier');

        // A new number typed with spaces/+92 is saved as 03XXXXXXXXX.
        $response = $this->actingAs($counselor, 'sanctum')
            ->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile", $base + ['identifier' => '+92 345 1234567']);
        $response->assertCreated();
        $this->assertSame('03451234567', $response->json('credentials.identifier'));
        $this->assertSame('03451234567', $lead->fresh()->nikahProfile->user->phone);
    }
}
