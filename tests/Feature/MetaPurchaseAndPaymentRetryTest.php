<?php

namespace Tests\Feature;

use App\Models\NikahProfile;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Owner, 29 Nov 2026: (1) Meta Purchase on fee confirm — value = fee, PKR,
// one event_id shared by the server event, the browser Pixel and the app;
// (2) a rejected payment can be paid again, with the reason shown.
class MetaPurchaseAndPaymentRetryTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        Setting::set('meta_pixel_id', '949596857930525');
        Setting::set('meta_conversions_api_token', 'test-token');
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
    }

    private function makeUser(string $role = null): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'Meta Test ' . self::$seq,
            'email' => 'meta-' . self::$seq . '@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now(), 'phone' => '0300555' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT)])->save();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function submittedProfile(array $attribution = []): NikahProfile
    {
        $profile = NikahProfile::create([
            'user_id' => $this->makeUser()->id,
            'age' => 28,
            'city' => 'Lahore',
            'guardian_name' => 'Guardian',
            'guardian_contact' => '03001234567',
        ]);
        $profile->forceFill([
            'payment_status' => 'submitted',
            'payment_amount' => 500,
            'verification_status' => 'pending',
            'meta_attribution' => $attribution ?: null,
        ])->save();

        return $profile;
    }

    public function test_confirming_the_fee_sends_a_purchase_with_value_currency_and_event_id(): void
    {
        $admin = $this->makeUser('admin');
        $profile = $this->submittedProfile(['source' => 'web', 'ua' => 'Mozilla/5.0', 'ip' => '1.2.3.4', 'fbp' => 'fb.1.123.456']);

        $this->actingAs($admin)->post(route('admin.nikah.payments.confirm', $profile))->assertRedirect();

        Http::assertSent(function (HttpRequest $request) use ($profile) {
            $event = $request['data'][0] ?? [];

            return str_contains($request->url(), '/949596857930525/events')
                && $event['event_name'] === 'Purchase'
                && $event['event_id'] === 'nikah_fee_' . $profile->id
                && $event['action_source'] === 'website'
                && $event['custom_data']['value'] === 500.0
                && $event['custom_data']['currency'] === 'PKR'
                && $event['user_data']['client_user_agent'] === 'Mozilla/5.0'
                && $event['user_data']['fbp'] === 'fb.1.123.456';
        });
    }

    public function test_without_stored_browser_signals_the_purchase_is_system_generated(): void
    {
        $admin = $this->makeUser('admin');
        $profile = $this->submittedProfile(['source' => 'app', 'ip' => '1.2.3.4']);

        $this->actingAs($admin)->post(route('admin.nikah.payments.confirm', $profile));

        Http::assertSent(fn (HttpRequest $r) => ($r['data'][0]['action_source'] ?? null) === 'system_generated'
            && $r['data'][0]['event_id'] === 'nikah_fee_' . $profile->id);
    }

    public function test_the_browser_gets_the_same_purchase_once_on_the_next_visit(): void
    {
        $profile = $this->submittedProfile();
        $profile->forceFill(['payment_status' => 'confirmed', 'payment_conversion_sent_at' => now()])->save();

        $first = $this->actingAs($profile->user)->get('/dashboard');
        $first->assertSee('nikah_fee_' . $profile->id, false)->assertSee("fbq('track', 'Purchase'", false);
        $this->assertNotNull($profile->fresh()->payment_conversion_browser_at);

        $this->actingAs($profile->user)->get('/dashboard')->assertDontSee('nikah_fee_' . $profile->id, false);
    }

    public function test_a_rejected_payment_shows_the_reason_and_can_be_paid_again(): void
    {
        $admin = $this->makeUser('admin');
        $profile = $this->submittedProfile();

        $this->actingAs($admin)->post(route('admin.nikah.payments.reject', $profile), ['payment_rejection_reason' => 'Screenshot unclear']);

        $this->actingAs($profile->user)->getJson('/api/v1/nikah/profile')
            ->assertOk()
            ->assertJsonPath('profile.payment_status', 'rejected')
            ->assertJsonPath('profile.payment_rejection_reason', 'Screenshot unclear');

        $this->actingAs($profile->user)->post('/api/v1/nikah/payment', [
            'payment_method' => 'jazzcash',
            'payment_screenshot' => \Illuminate\Http\UploadedFile::fake()->image('proof.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('payment_status', 'submitted');

        $this->assertSame('submitted', $profile->fresh()->payment_status);
        $this->assertSame('app', $profile->fresh()->meta_attribution['source']);
    }

    public function test_repaying_after_a_revoked_confirmation_goes_back_to_review(): void
    {
        $admin = $this->makeUser('admin');
        $profile = $this->submittedProfile();
        $profile->forceFill(['payment_status' => 'confirmed', 'verification_status' => 'verified'])->save();

        $this->actingAs($admin)->post(route('admin.nikah.payments.reject', $profile), ['payment_rejection_reason' => 'Fake receipt']);
        $this->assertSame('rejected', $profile->fresh()->verification_status);

        $profile->forceFill(['payment_status' => 'submitted'])->save();
        $this->actingAs($admin)->post(route('admin.nikah.payments.confirm', $profile));

        $this->assertSame('pending', $profile->fresh()->verification_status);
    }
}
