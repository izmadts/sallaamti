<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\MatchmakingRequirement;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// Owner, 24 Dec 2026: a Nikah Counselor gets no free Browse. Profiles show
// only inside one of their verified clients, matched to that client's
// requirements, and can be shortlisted only from there.
class NcBrowseRestrictedToClientsTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        Notification::fake();
    }

    private function makeUser(?string $role = null, ?string $gender = null, ?string $name = null): User
    {
        self::$seq++;
        $user = User::create([
            'name' => $name ?? 'Test User ' . self::$seq,
            'email' => 'nc-pool-' . self::$seq . '@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now(), 'gender' => $gender])->save();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function makeProfile(string $gender, string $city, bool $visible = true, ?string $name = null, bool $verified = true): NikahProfile
    {
        $profile = NikahProfile::create([
            'user_id' => $this->makeUser(null, $gender, $name)->id,
            'age' => 28,
            'city' => $city,
            'guardian_name' => 'Test Guardian',
            'guardian_contact' => '03001234567',
        ]);
        $profile->forceFill([
            'is_active' => true,
            'verification_status' => $verified ? 'verified' : 'pending',
            'payment_status' => $verified ? 'confirmed' : 'pending',
            'visibility' => $visible ? 'public' : 'confidential',
            'matchmaking_opt_in_at' => $visible ? now() : null,
            'public_token' => 'tok' . self::$seq . 'x' . $profile->id,
        ])->save();

        return $profile;
    }

    // A male client of $counselor, verified unless told otherwise, who
    // must have a Lahore match.
    private function makeClient(User $counselor, bool $verified = true, bool $withRequirements = true): Lead
    {
        $own = $this->makeProfile('male', 'Lahore', false, null, $verified);
        $lead = Lead::create([
            'name' => 'Client ' . (++self::$seq),
            'phone' => '03001112233',
            'source' => 'manual',
            'status' => 'contacted',
            'gender' => 'male',
            'assigned_to' => $counselor->id,
            'created_by' => $counselor->id,
            'nikah_profile_id' => $own->id,
        ]);

        if ($withRequirements) {
            $requirement = MatchmakingRequirement::create(['lead_id' => $lead->id, 'nikah_profile_id' => $own->id, 'created_by' => $counselor->id]);
            $requirement->items()->create(['requirement_type' => 'city', 'requirement_value' => 'Lahore', 'priority' => 'must_have']);
        }

        return $lead;
    }

    public function test_plain_browse_is_gone_for_a_counselor(): void
    {
        $nc = $this->makeUser('matchmaker');
        $this->makeProfile('female', 'Lahore');

        $this->actingAs($nc)->getJson('/api/v1/matchmaker/browse')
            ->assertOk()
            ->assertJsonPath('profiles', [])
            ->assertJsonPath('total', 0)
            ->assertJsonPath('restricted', true);

        $this->actingAs($nc)->get(route('matchmaker.nikah.index'))->assertRedirect(route('matchmaker.clients.index'));
        $this->actingAs($nc)->get(route('dashboard'))->assertDontSee('Browse Nikah Profiles');

        $admin = $this->makeUser('admin');
        $admin->assignRole('matchmaker');
        $this->actingAs($admin)->get(route('matchmaker.nikah.index'))->assertOk();
    }

    public function test_client_pick_lists_only_profiles_matching_the_requirements(): void
    {
        $nc = $this->makeUser('matchmaker');
        $lead = $this->makeClient($nc);
        $match = $this->makeProfile('female', 'Lahore');
        $wrongCity = $this->makeProfile('female', 'Karachi');
        $sameGender = $this->makeProfile('male', 'Lahore');
        $hidden = $this->makeProfile('female', 'Lahore', false);

        $response = $this->actingAs($nc)->getJson('/api/v1/matchmaker/browse?lead_id=' . $lead->id)->assertOk();
        $this->assertSame([$match->id], collect($response->json('profiles'))->pluck('id')->all());
        $this->assertSame('female', $response->json('applied_filters.gender_locked'));

        // A city filter typed by the counselor cannot widen the pool.
        $ids = collect($this->actingAs($nc)->getJson('/api/v1/matchmaker/browse?lead_id=' . $lead->id . '&city=Karachi')->json('profiles'))->pluck('id');
        $this->assertSame([], $ids->all());
        $this->assertNotContains($wrongCity->id, $ids);
        $this->assertNotContains($sameGender->id, $ids);
        $this->assertNotContains($hidden->id, $ids);
    }

    public function test_unverified_other_counselors_and_unrequired_clients_list_nothing(): void
    {
        $nc = $this->makeUser('matchmaker');
        $this->makeProfile('female', 'Lahore');

        $unverified = $this->makeClient($nc, verified: false);
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/browse?lead_id=' . $unverified->id)
            ->assertOk()->assertJsonPath('profiles', [])
            ->assertJsonPath('message', __('db.This client is not verified yet. Customer service verifies them first; then you can build the shortlist and send proposals.'));

        $noReq = $this->makeClient($nc, withRequirements: false);
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/browse?lead_id=' . $noReq->id)
            ->assertOk()->assertJsonPath('profiles', []);

        $otherLead = $this->makeClient($this->makeUser('matchmaker'));
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/browse?lead_id=' . $otherLead->id)
            ->assertOk()->assertJsonPath('profiles', []);
    }

    public function test_shortlist_and_proposals_accept_only_matching_profiles(): void
    {
        $nc = $this->makeUser('matchmaker');
        $lead = $this->makeClient($nc);
        $match = $this->makeProfile('female', 'Lahore');
        $wrongCity = $this->makeProfile('female', 'Karachi');

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/shortlist", ['nikah_profile_id' => $wrongCity->id])->assertStatus(422);
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/shortlist", ['nikah_profile_id' => $match->id])->assertCreated();

        $this->actingAs($nc)->from(route('matchmaker.clients.show', $lead))
            ->post(route('matchmaker.clients.shortlist.add', $lead), ['nikah_profile_id' => $wrongCity->id])
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('lead_shortlist_items', ['lead_id' => $lead->id, 'nikah_profile_id' => $wrongCity->id]);

        // A team manager is not limited.
        $admin = $this->makeUser('admin');
        $admin->assignRole('matchmaker');
        $this->actingAs($admin)->postJson("/api/v1/matchmaker/clients/{$lead->id}/shortlist", ['nikah_profile_id' => $wrongCity->id])->assertCreated();
    }

    public function test_profile_page_opens_only_for_a_clients_candidate(): void
    {
        $nc = $this->makeUser('matchmaker');
        $this->makeClient($nc);
        $match = $this->makeProfile('female', 'Lahore');
        $wrongCity = $this->makeProfile('female', 'Karachi');

        $this->actingAs($nc)->getJson("/api/v1/matchmaker/browse/{$match->id}")->assertOk();
        $this->actingAs($nc)->getJson("/api/v1/matchmaker/browse/{$wrongCity->id}")->assertNotFound();
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/browse/{$wrongCity->id}/request-contact")->assertNotFound();
        $this->actingAs($nc)->get(route('matchmaker.nikah.show', $match))->assertOk();
        $this->actingAs($nc)->get(route('matchmaker.nikah.show', $wrongCity))->assertNotFound();
    }

    public function test_client_page_shows_matches_and_no_free_search(): void
    {
        $nc = $this->makeUser('matchmaker');
        $lead = $this->makeClient($nc);
        $this->makeProfile('female', 'Lahore', true, 'Pool Match Person');
        $this->makeProfile('female', 'Karachi', true, 'Pool Other Person');

        $this->actingAs($nc)->get(route('matchmaker.clients.show', $lead) . '?search_city=Karachi&search_gender=female')
            ->assertOk()
            ->assertSee('Pool Match Person')
            ->assertDontSee('Pool Other Person')
            ->assertDontSee('Search verified profiles to add');
    }
}
