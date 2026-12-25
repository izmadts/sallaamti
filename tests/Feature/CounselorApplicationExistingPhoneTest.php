<?php

namespace Tests\Feature;

use App\Models\MatchmakerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Live log 24-25 Dec 2026: applying with a mobile number that already had a
// member account (under another email) crashed with a 500 on
// users_phone_unique.
class CounselorApplicationExistingPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Role::findOrCreate('member');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Test Applicant',
            'guardian_name' => 'Test Guardian',
            'mobile_number' => '+92 345 1234567',
            'email' => 'new-applicant@example.com',
            'gender' => 'female',
            'age' => 30,
            'marital_status' => 'married',
            'qualification' => array_key_first(MatchmakerApplication::QUALIFICATIONS),
            'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
            'payout_method' => 'jazzcash',
            'payout_account_title' => 'Test Applicant',
            'payout_account_number' => '03451234567',
            'consent_accepted' => '1',
            'terms_accepted' => '1',
            'password' => 'Test-Pass-123',
            'password_confirmation' => 'Test-Pass-123',
        ], $overrides);
    }

    public function test_existing_phone_with_its_password_links_that_account(): void
    {
        $member = User::factory()->create(['phone' => '03451234567', 'password' => Hash::make('Test-Pass-123')]);

        $this->postJson('/api/v1/nikah-counselor-application', $this->payload())->assertCreated();

        $this->assertSame($member->id, MatchmakerApplication::first()->user_id);
        $this->assertSame(1, User::count());
    }

    public function test_existing_phone_with_another_password_gets_a_form_error_not_a_500(): void
    {
        User::factory()->create(['phone' => '03451234567', 'password' => Hash::make('Someone-Else-9')]);

        $this->postJson('/api/v1/nikah-counselor-application', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('mobile_number');

        $this->assertSame(0, MatchmakerApplication::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_new_phone_still_creates_a_new_account(): void
    {
        $this->postJson('/api/v1/nikah-counselor-application', $this->payload())->assertCreated();

        $this->assertSame(1, User::where('email', 'new-applicant@example.com')->count());
    }
}
