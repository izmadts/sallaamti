<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// The simplified Nikah Counselor app (owner decisions, 28 Nov 2026):
// verification state per client, today's tasks + customer-service number on
// the dashboard, automatic consent when a batch is started, and the
// package-only Quality Score.
class NcAppSimplificationApiTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function makeUser(): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'NC Test ' . self::$seq,
            'email' => 'nc-test-' . self::$seq . '@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true])->save();

        return $user;
    }

    private function makeCounselor(): User
    {
        $user = $this->makeUser();
        $user->assignRole('matchmaker');

        return $user;
    }

    private function makeProfile(string $verification = 'pending', string $payment = 'unpaid'): NikahProfile
    {
        $profile = NikahProfile::create([
            'user_id' => $this->makeUser()->id,
            'age' => 28,
            'city' => 'Lahore',
            'guardian_name' => 'Guardian',
            'guardian_contact' => '03001234567',
        ]);
        $profile->forceFill(['verification_status' => $verification, 'payment_status' => $payment])->save();

        return $profile;
    }

    private function makeLead(User $counselor, ?NikahProfile $profile = null, string $status = 'contacted'): Lead
    {
        $lead = Lead::create([
            'name' => 'Client ' . (++self::$seq),
            'assigned_to' => $counselor->id,
            'created_by' => $counselor->id,
            'nikah_profile_id' => $profile?->id,
        ]);
        $lead->forceFill(['status' => $status])->saveQuietly();

        return $lead;
    }

    public function test_clients_report_their_verification_state(): void
    {
        $nc = $this->makeCounselor();
        $notRegistered = $this->makeLead($nc);
        $pending = $this->makeLead($nc, $this->makeProfile());
        $rejected = $this->makeLead($nc, $this->makeProfile('rejected'));
        $verified = $this->makeLead($nc, $this->makeProfile('verified', 'confirmed'));

        $states = collect($this->actingAs($nc)->getJson('/api/v1/matchmaker/clients')->assertOk()->json('clients'))
            ->pluck('verification_state', 'id');

        $this->assertSame('not_registered', $states[$notRegistered->id]);
        $this->assertSame('pending', $states[$pending->id]);
        $this->assertSame('rejected', $states[$rejected->id]);
        $this->assertSame('verified', $states[$verified->id]);

        $this->actingAs($nc)->getJson("/api/v1/matchmaker/clients/{$pending->id}")
            ->assertOk()
            ->assertJsonPath('client.verification_state', 'pending');
    }

    public function test_dashboard_lists_todays_tasks_and_the_customer_service_number(): void
    {
        $nc = $this->makeCounselor();
        $newLead = $this->makeLead($nc, null, 'new');
        $unregistered = $this->makeLead($nc);
        $pending = $this->makeLead($nc, $this->makeProfile());
        $verified = $this->makeLead($nc, $this->makeProfile('verified', 'confirmed'));

        $response = $this->actingAs($nc)->getJson('/api/v1/matchmaker/dashboard')->assertOk();
        $tasks = collect($response->json('tasks'))->pluck('task', 'id');

        $this->assertSame('call', $tasks[$newLead->id]);
        $this->assertSame('register', $tasks[$unregistered->id]);
        $this->assertSame('verify', $tasks[$pending->id]);
        $this->assertSame('requirements', $tasks[$verified->id]);
        // Ordered by the app's flow: call before register before verify.
        $this->assertSame([$newLead->id, $unregistered->id, $pending->id, $verified->id], collect($response->json('tasks'))->pluck('id')->all());
        $response->assertJsonStructure(['support' => ['whatsapp_number']]);
    }

    public function test_starting_a_batch_records_consent_automatically(): void
    {
        $nc = $this->makeCounselor();
        $lead = $this->makeLead($nc, $this->makeProfile('verified', 'confirmed'));
        $this->assertFalse($lead->hasActiveConsent('matchmaking_participation'));

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/proposal-batches")->assertCreated();

        $this->assertTrue($lead->fresh()->hasActiveConsent('matchmaking_participation'));
    }

    public function test_quality_score_is_package_conversion_only(): void
    {
        $nc = $this->makeCounselor();
        $withPackage = $this->makeLead($nc, $this->makeProfile('verified', 'confirmed'));
        $this->makeLead($nc, $this->makeProfile('verified', 'confirmed'));
        $this->makeLead($nc, $this->makeProfile()); // pending: not eligible yet
        $withPackage->forceFill(['nikah_package_id' => $this->packageId()])->saveQuietly();

        $this->actingAs($nc)->getJson('/api/v1/matchmaker/performance')
            ->assertOk()
            ->assertJsonPath('stats.packages_sold', 1)
            ->assertJsonPath('stats.eligible_clients', 2)
            ->assertJsonPath('score.package_conversion_rate', 50)
            ->assertJsonPath('score.overall', 50);
    }

    public function test_representative_clients_skip_call_register_and_verify(): void
    {
        $nc = $this->makeCounselor();
        $rep = $this->makeUser();
        $preparing = $this->makeLead($nc, $this->makeProfile(), 'new');
        $ready = $this->makeLead($nc, $this->makeProfile('verified', 'confirmed'), 'new');
        $preparing->forceFill(['created_by' => $rep->id])->saveQuietly();
        $ready->forceFill(['created_by' => $rep->id])->saveQuietly();

        $tasks = collect($this->actingAs($nc)->getJson('/api/v1/matchmaker/dashboard')->assertOk()->json('tasks'))->pluck('task', 'id');

        $this->assertArrayNotHasKey($preparing->id, $tasks->all());
        $this->assertSame('requirements', $tasks[$ready->id]);

        $this->actingAs($nc)->getJson("/api/v1/matchmaker/clients/{$ready->id}")
            ->assertJsonPath('client.is_own_client', false);
    }

    public function test_clients_can_be_found_by_profile_number(): void
    {
        $nc = $this->makeCounselor();
        $profile = $this->makeProfile();
        $lead = $this->makeLead($nc, $profile);
        $this->makeLead($nc, $this->makeProfile());

        foreach ([(string) $profile->id, '#' . $profile->id] as $term) {
            $ids = collect($this->actingAs($nc)->getJson('/api/v1/matchmaker/clients?search=' . urlencode($term))->assertOk()->json('clients'))->pluck('id');
            $this->assertContains($lead->id, $ids->all(), "search '{$term}'");
        }
    }

    public function test_browse_can_look_up_a_profile_number(): void
    {
        $nc = $this->makeCounselor();
        $wanted = $this->makeProfile('verified', 'confirmed');
        $other = $this->makeProfile('verified', 'confirmed');
        foreach ([$wanted, $other] as $p) {
            $p->forceFill(['is_active' => true, 'visibility' => 'members_only', 'matchmaking_opt_in_at' => now()])->save();
        }

        // Owner, 24 Dec 2026: a plain counselor has no free browse at all
        // (see ClientCandidatePool); only a team manager looks up by number.
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/browse?profile_id=%23' . $wanted->id)
            ->assertOk()->assertJsonPath('profiles', [])->assertJsonPath('restricted', true);

        $nc->assignRole('admin');
        $ids = collect($this->actingAs($nc->fresh())->getJson('/api/v1/matchmaker/browse?profile_id=%23' . $wanted->id)->assertOk()->json('profiles'))->pluck('id');

        $this->assertSame([$wanted->id], $ids->all());
    }

    public function test_nc_inbox_hides_member_app_notifications(): void
    {
        $nc = $this->makeCounselor();
        foreach ([\App\Notifications\MatchmakerLeadAssigned::class, \App\Notifications\NikahInterestReceived::class] as $type) {
            $nc->notifications()->create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => $type,
                'data' => ['type' => class_basename($type), 'message' => $type],
            ]);
        }

        $this->actingAs($nc)->getJson('/api/v1/matchmaker/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.type', 'MatchmakerLeadAssigned')
            ->assertJsonPath('unread_count', 1);
    }

    public function test_counselor_verification_fee_screens_are_open_by_default_and_can_be_locked(): void
    {
        // Owner, 24 Dec 2026: counselors collect the fee like CR does.
        $nc = $this->makeCounselor();
        $lead = $this->makeLead($nc, $this->makeProfile());

        $this->actingAs($nc)->get(route('matchmaker.nikah.profiles.create.step', 'payment'))->assertOk();
        $this->actingAs($nc)->getJson('/api/v1/auth/me')->assertJsonPath('user.can_collect_verification_fee', true);

        // The switch locks the counselor screens again.
        config(['services.nikah.nc_collects_verification_fee' => false]);
        $this->actingAs($nc)->get(route('matchmaker.nikah.profiles.create.step', 'payment'))->assertNotFound();
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile/payment", [])->assertForbidden();
    }

    public function test_interests_list_skips_interests_whose_profile_was_deleted(): void
    {
        $nc = $this->makeCounselor();
        $client = $this->makeProfile('verified', 'confirmed');
        $this->makeLead($nc, $client);
        $sender = $this->makeProfile('verified', 'confirmed');
        $gone = $this->makeProfile('verified', 'confirmed');
        \App\Models\NikahInterest::create(['sender_profile_id' => $sender->id, 'receiver_profile_id' => $client->id, 'status' => 'pending']);
        \App\Models\NikahInterest::create(['sender_profile_id' => $gone->id, 'receiver_profile_id' => $client->id, 'status' => 'pending']);
        \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = OFF');
        \Illuminate\Support\Facades\DB::table('nikah_profiles')->where('id', $gone->id)->delete();
        \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = ON');

        $this->actingAs($nc)->getJson('/api/v1/matchmaker/interests')
            ->assertOk()
            ->assertJsonCount(1, 'interests')
            ->assertJsonPath('interests.0.sender.id', $sender->id);
    }

    // Owner, 27 Dec 2026: the Interests page shows who sent what to whom,
    // the sender's profile opens for the counselor, and sent interests too.
    public function test_interests_show_both_sides_and_the_sender_profile_opens(): void
    {
        $nc = $this->makeCounselor();
        $client = $this->makeProfile('verified', 'confirmed');
        $lead = $this->makeLead($nc, $client);
        $sender = $this->makeProfile('verified', 'confirmed');
        $sender->forceFill(['city' => 'Multan', 'education' => 'Masters', 'profession' => 'Teacher'])->save();
        $wanted = $this->makeProfile('verified', 'confirmed');
        \App\Models\NikahInterest::create(['sender_profile_id' => $sender->id, 'receiver_profile_id' => $client->id, 'status' => 'pending']);
        \App\Models\NikahInterest::create(['sender_profile_id' => $client->id, 'receiver_profile_id' => $wanted->id, 'status' => 'declined', 'responded_at' => now()]);

        $res = $this->actingAs($nc)->getJson('/api/v1/matchmaker/interests')->assertOk();
        $res->assertJsonPath('interests.0.receiver.id', $client->id)
            ->assertJsonPath('interests.0.receiver.lead_id', $lead->id)
            ->assertJsonPath('interests.0.sender.city', 'Multan')
            ->assertJsonPath('interests.0.sender.education', 'Masters')
            ->assertJsonPath('interests.0.sender.profession', 'Teacher')
            ->assertJsonMissingPath('interests.0.sender.name')
            ->assertJsonPath('sent.0.client.id', $client->id)
            ->assertJsonPath('sent.0.other.id', $wanted->id)
            ->assertJsonPath('sent.0.status', 'declined');

        // The sender's (and the asked person's) profile opens for this counselor only.
        $this->actingAs($nc)->getJson("/api/v1/matchmaker/browse/{$sender->id}")->assertOk()->assertJsonPath('profile.id', $sender->id);
        $this->actingAs($nc)->getJson("/api/v1/matchmaker/browse/{$wanted->id}")->assertOk();
        $this->actingAs($this->makeCounselor())->getJson("/api/v1/matchmaker/browse/{$sender->id}")->assertNotFound();
    }

    public function test_a_registered_client_whose_lead_moved_on_leaves_the_old_counselors_interests(): void
    {
        $first = $this->makeCounselor();
        $second = $this->makeCounselor();
        $client = $this->makeProfile('verified', 'confirmed');
        $client->forceFill(['created_by' => $first->id])->save();
        $this->makeLead($second, $client);
        $interest = \App\Models\NikahInterest::create(['sender_profile_id' => $this->makeProfile('verified', 'confirmed')->id, 'receiver_profile_id' => $client->id, 'status' => 'pending']);

        $this->actingAs($first)->getJson('/api/v1/matchmaker/interests')->assertOk()->assertJsonCount(0, 'interests');
        $this->actingAs($first)->postJson("/api/v1/matchmaker/interests/{$interest->id}/decline")->assertForbidden();
        $this->actingAs($second)->getJson('/api/v1/matchmaker/interests')->assertOk()->assertJsonCount(1, 'interests');
    }

    public function test_client_detail_has_a_share_text_and_app_activity_from_sign_in(): void
    {
        $nc = $this->makeCounselor();
        $profile = $this->makeProfile('verified', 'confirmed');
        $profile->forceFill(['education' => "Bachelor's", 'marital_status' => 'never_married'])->save();
        $lead = $this->makeLead($nc, $profile);
        // The client signed in to the member app (no notification token).
        $profile->user->createToken('app')->accessToken->forceFill(['last_used_at' => now()])->save();

        $client = $this->actingAs($nc)->getJson("/api/v1/matchmaker/clients/{$lead->id}")->assertOk()->json('client');

        $this->assertStringContainsString('#' . $profile->id, $client['share_text']);
        $this->assertStringContainsString("Bachelor's", $client['share_text']);
        $this->assertStringNotContainsString($profile->user->email, $client['share_text']);
        $this->assertNotNull($client['member_app_last_seen_at']);
    }

    private function packageId(): int
    {
        return \App\Models\NikahPackage::create([
            'name' => 'Test Package',
            'slug' => 'test-package-' . (++self::$seq),
            'price' => 1000,
        ])->id;
    }
}
