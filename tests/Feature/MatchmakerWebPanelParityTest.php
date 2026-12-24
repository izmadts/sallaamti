<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\MatchProposal;
use App\Models\NikahProfile;
use App\Models\ProposalBatch;
use App\Models\User;
use App\Support\LeadJourney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// Owner, 24 Dec 2026: the Nikah Counselor web panel (/matchmaker) must work
// the same way as the NC app and the admin lead pages, with no stale options.
class MatchmakerWebPanelParityTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        Notification::fake();
    }

    private function makeUser(?string $role = null): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'Test User ' . self::$seq,
            'email' => 'mm-parity-' . self::$seq . '@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function makeProfile(bool $verified = true, bool $visible = true): NikahProfile
    {
        $profile = NikahProfile::create([
            'user_id' => $this->makeUser()->id,
            'age' => 28,
            'city' => 'Lahore',
            'guardian_name' => 'Test Guardian',
            'guardian_contact' => '03001234567',
        ]);
        $profile->forceFill([
            'is_active' => true,
            'verification_status' => $verified ? 'verified' : 'pending',
            'payment_status' => $verified ? 'confirmed' : 'pending',
            'visibility' => $visible ? 'public' : 'confidential',
            'matchmaking_opt_in_at' => $visible ? now() : null,
        ])->save();

        return $profile;
    }

    private function makeLead(User $counselor, ?NikahProfile $profile = null, array $extra = []): Lead
    {
        return Lead::create(array_merge([
            'name' => 'Client ' . (++self::$seq),
            'phone' => '03001112233',
            'source' => 'manual',
            'status' => 'new',
            'assigned_to' => $counselor->id,
            'created_by' => $counselor->id,
            'nikah_profile_id' => $profile?->id,
        ], $extra));
    }

    public function test_counselor_cannot_set_verified_by_hand_and_blank_phone_keeps_number(): void
    {
        $counselor = $this->makeUser('matchmaker');
        $lead = $this->makeLead($counselor);

        $this->actingAs($counselor)
            ->put(route('matchmaker.clients.update', $lead), ['name' => $lead->name, 'source' => 'manual', 'status' => 'verified'])
            ->assertSessionHasErrors('status');

        $this->actingAs($counselor)
            ->put(route('matchmaker.clients.update', $lead), ['name' => $lead->name, 'source' => 'manual', 'status' => 'reached', 'phone' => '', 'city' => 'lahore'])
            ->assertSessionHasNoErrors();

        $lead->refresh();
        $this->assertSame('reached', $lead->status);
        $this->assertSame('03001112233', $lead->phone);
        $this->assertNotNull($lead->city);
    }

    public function test_status_change_timeline_uses_the_shown_label(): void
    {
        $counselor = $this->makeUser('matchmaker');
        $lead = $this->makeLead($counselor);

        $this->actingAs($counselor)->put(route('matchmaker.clients.update', $lead), [
            'name' => $lead->name, 'source' => 'manual', 'status' => 'contacted', 'next_follow_up_at' => now()->addDay()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertTrue($lead->timelineEvents()->where('description', 'Status changed to Follow-up.')->exists());
    }

    public function test_unverified_client_cannot_be_shortlisted_or_batched(): void
    {
        $counselor = $this->makeUser('matchmaker');
        $lead = $this->makeLead($counselor, $this->makeProfile(verified: false, visible: false));
        $candidate = $this->makeProfile();

        $this->actingAs($counselor)->post(route('matchmaker.clients.shortlist.add', $lead), ['nikah_profile_id' => $candidate->id])
            ->assertSessionHas('error');
        $this->actingAs($counselor)->post(route('matchmaker.clients.batches.create', $lead))
            ->assertSessionHas('error');

        $this->assertSame(0, $lead->shortlistItems()->count());
        $this->assertSame(0, ProposalBatch::where('lead_id', $lead->id)->count());
    }

    public function test_hidden_profiles_cannot_be_opened_or_shortlisted(): void
    {
        $counselor = $this->makeUser('matchmaker');
        $lead = $this->makeLead($counselor, $this->makeProfile());
        $hidden = $this->makeProfile(visible: false);

        $this->actingAs($counselor)->get(route('matchmaker.nikah.show', $hidden))->assertNotFound();
        $this->actingAs($counselor)->post(route('matchmaker.clients.shortlist.add', $lead), ['nikah_profile_id' => $hidden->id])
            ->assertSessionHas('error');

        // Their own (linked) client's profile still opens.
        $own = $this->makeProfile(verified: false, visible: false);
        $this->makeLead($counselor, $own);
        $this->actingAs($counselor)->get(route('matchmaker.nikah.show', $own))->assertOk();
    }

    public function test_profile_linked_to_another_client_cannot_be_taken(): void
    {
        $counselor = $this->makeUser('matchmaker');
        $other = $this->makeUser('matchmaker');
        $profile = $this->makeProfile();
        $this->makeLead($other, $profile);
        $lead = $this->makeLead($counselor);

        $this->actingAs($counselor)->post(route('matchmaker.clients.link-profile', $lead), ['nikah_profile_id' => $profile->id])
            ->assertSessionHas('error');
        $this->assertNull($lead->fresh()->nikah_profile_id);
    }

    public function test_sent_batch_cannot_be_sent_again_on_web_or_app(): void
    {
        $counselor = $this->makeUser('matchmaker');
        $lead = $this->makeLead($counselor, $this->makeProfile());
        $batch = ProposalBatch::create([
            'lead_id' => $lead->id, 'nikah_profile_id' => $lead->nikah_profile_id,
            'matchmaker_id' => $counselor->id, 'batch_number' => 1, 'status' => 'draft',
        ]);
        $proposal = MatchProposal::create(['proposal_batch_id' => $batch->id, 'candidate_profile_id' => $this->makeProfile()->id]);

        $this->actingAs($counselor)->post(route('matchmaker.clients.batches.send', [$lead, $batch]))->assertSessionHas('status');
        $this->assertSame('sent', $batch->fresh()->status);

        $proposal->update(['status' => 'responded', 'response' => 'interested']);

        $this->actingAs($counselor)->post(route('matchmaker.clients.batches.send', [$lead, $batch]))->assertSessionHas('error');
        $this->actingAs($counselor, 'sanctum')
            ->postJson("/api/v1/matchmaker/clients/{$lead->id}/proposal-batches/{$batch->id}/send")
            ->assertStatus(422);

        $this->assertSame('interested', $proposal->fresh()->response);
        $this->assertSame('responded', $proposal->fresh()->status);
    }

    public function test_journey_has_no_consent_step_and_pages_render(): void
    {
        $this->assertArrayNotHasKey('consent', LeadJourney::STAGES);

        $counselor = $this->makeUser('matchmaker');
        $lead = $this->makeLead($counselor, $this->makeProfile(verified: false, visible: false), ['next_follow_up_at' => now()->subDay()]);

        $this->actingAs($counselor)->get(route('matchmaker.clients.index', ['due' => 1]))
            ->assertOk()->assertSee($lead->name)->assertSee('WhatsApp');
        $this->actingAs($counselor)->get(route('matchmaker.clients.show', $lead))
            ->assertOk()->assertDontSee('Record Consent')->assertSee('Verification pending');
        $this->actingAs($counselor)->get(route('dashboard.matchmaker'))->assertOk();
    }
}
