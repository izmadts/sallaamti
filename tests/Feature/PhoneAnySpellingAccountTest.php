<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// 25 Dec 2026: NormalizeFormInput now sends every phone as 03XXXXXXXXX, while
// older accounts keep the spelling they were saved with (+92 ..., 92...). An
// exact-text lookup would treat that member as new and open a second account.
class PhoneAnySpellingAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Role::findOrCreate('member');
    }

    public function test_otp_login_finds_an_account_stored_with_another_spelling(): void
    {
        $member = User::factory()->create(['phone' => '+92 345 1234567', 'email' => 'member@example.com']);

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0345-1234567', 'email' => 'member@example.com'])
            ->assertSuccessful();

        $otp = OtpCode::latest('id')->first();
        $this->assertSame('login', $otp->purpose);
        $this->assertSame($member->id, $otp->user_id);

        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '03451234567', 'code' => $otp->code, 'email' => 'member@example.com',
        ])->assertOk();

        $this->assertSame(1, User::count());
    }

    public function test_registering_a_number_already_on_an_account_in_another_spelling_is_refused(): void
    {
        User::factory()->create(['phone' => '923451234567']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Second Person',
            'email' => 'second@example.com',
            'phone' => '03451234567',
            'password' => 'Test-Pass-123',
            'password_confirmation' => 'Test-Pass-123',
        ])->assertStatus(422)->assertJsonValidationErrors('phone');

        $this->assertSame(1, User::count());
    }
}
