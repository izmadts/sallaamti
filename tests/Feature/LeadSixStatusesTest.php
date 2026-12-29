<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 21 Nov 2026: leads have six statuses — New, Follow-up, Account
// Created, Profile · Payment Pending, Verified, Closed. Old keys are folded
// in by leads:sync-statuses, with a timeline note per lead.
class LeadSixStatusesTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    private function makeUser(?string $phone = null): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'Lead Test ' . self::$seq,
            'email' => 'lead-six-' . self::$seq . '@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true, 'phone' => $phone])->save();

        return $user;
    }

    private function makeProfile(string $verification): NikahProfile
    {
        $profile = NikahProfile::create([
            'user_id' => $this->makeUser()->id,
            'age' => 28,
            'city' => 'Lahore',
            'guardian_name' => 'Guardian',
            'guardian_contact' => '03001234567',
        ]);
        $profile->forceFill(['verification_status' => $verification])->save();

        return $profile;
    }

    private function legacyLead(string $status, ?int $profileId = null): Lead
    {
        $lead = Lead::create(['name' => 'L' . (++self::$seq), 'source' => 'manual', 'nikah_profile_id' => $profileId]);
        $lead->forceFill(['status' => $status])->saveQuietly();

        return $lead;
    }

    public function test_the_owners_statuses_in_order(): void
    {
        // Owner: six on 21 Nov 2026, plus Contacted, No WhatsApp, Not
        // Interested and Wrong Number on 30 Nov 2026; those last two removed
        // again on 29 Dec 2026 (Closed + reason). Old rows keep their label.
        $this->assertSame(
            ['new', 'reached', 'contacted', 'no_whatsapp', 'account_registered', 'pending_payment', 'verified', 'closed'],
            Lead::statusKeys()
        );
        $this->assertSame('Contacted', Lead::statusLabel('reached'));
        $this->assertSame('Wrong Number', Lead::statusLabel('number_not_valid'));
        $this->assertArrayNotHasKey('not_interested', Lead::statusOptions());
    }

    public function test_leads_folded_into_closed_on_29_nov_stay_closed(): void
    {
        $lead = $this->legacyLead('closed');
        MatchmakingTimelineEvent::log($lead, null, 'status_changed', 'Status changed from "Not interested" to Closed (lead statuses reduced to six).');
        $wrong = $this->legacyLead('closed');
        MatchmakingTimelineEvent::log($wrong, null, 'status_changed', 'Status changed from "Number not valid" to Closed (lead statuses reduced to six).');
        $reallyClosed = $this->legacyLead('closed');

        $this->artisan('leads:sync-statuses')->assertSuccessful();

        $this->assertSame('closed', $lead->fresh()->status);
        $this->assertSame('closed', $wrong->fresh()->status);
        $this->assertSame('closed', $reallyClosed->fresh()->status);
    }

    public function test_status_from_profile(): void
    {
        $this->assertSame('verified', Lead::statusFromProfile($this->makeProfile('verified'), true));
        $this->assertSame('pending_payment', Lead::statusFromProfile($this->makeProfile('pending'), true));
        $this->assertSame('pending_payment', Lead::statusFromProfile($this->makeProfile('rejected'), true));
        $this->assertSame('account_registered', Lead::statusFromProfile(null, true));
        $this->assertNull(Lead::statusFromProfile(null, false));
    }

    public function test_sync_command_folds_old_statuses_into_the_six(): void
    {
        $map = [
            'hot' => 'contacted',
            'interested' => 'contacted',
            'paid' => 'verified',
            'matched' => 'verified',
        ];
        $leads = [];
        foreach ($map as $old => $new) {
            $leads[$old] = $this->legacyLead($old);
        }
        // 'registered' with an unverified profile -> Payment Pending.
        $leads['registered'] = $this->legacyLead('registered', $this->makeProfile('pending')->id);
        $map['registered'] = 'pending_payment';

        $this->artisan('leads:sync-statuses', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('hot', $leads['hot']->fresh()->status, 'dry run changes nothing');

        $this->artisan('leads:sync-statuses')->assertSuccessful();

        foreach ($map as $old => $new) {
            $this->assertSame($new, $leads[$old]->fresh()->status, "{$old} -> {$new}");
            $this->assertTrue(
                MatchmakingTimelineEvent::where('lead_id', $leads[$old]->id)->where('description', 'like', '%reduced to six%')->exists(),
                "timeline note for {$old}"
            );
        }
        $this->assertSame(0, Lead::whereNotIn('status', Lead::statusKeys())->count());
    }

    public function test_data_check_reports_and_links_phone_matches(): void
    {
        $user = $this->makeUser('+92 300 1112233');
        // Old data: profiles made before own-profile leads existed (29 Dec 2026).
        $profile = NikahProfile::withoutEvents(fn () => NikahProfile::create([
            'user_id' => $user->id, 'age' => 30, 'city' => 'Lahore',
            'guardian_name' => 'G', 'guardian_contact' => '03001234567',
            'verification_status' => 'verified',
        ]));
        $lead = $this->legacyLead('contacted');
        $lead->forceFill(['phone' => '0300-111 2233'])->saveQuietly();
        $wrong = $this->legacyLead('verified', NikahProfile::withoutEvents(fn () => $this->makeProfile('pending'))->id);
        $deletedProfile = NikahProfile::withoutEvents(fn () => $this->makeProfile('verified'));
        $dangling = $this->legacyLead('verified', $deletedProfile->id);

        \Illuminate\Support\Facades\DB::table('nikah_profiles')->where('id', $deletedProfile->id)->delete();

        $this->artisan('leads:data-check')
            ->expectsOutputToContain('1. Verified profiles with no linked lead: 1')
            ->expectsOutputToContain('should be 0): 2')
            ->expectsOutputToContain('3. Unlinked leads whose phone matches an account: 1 (1 with a Nikah profile)')
            ->assertSuccessful();
        $this->assertNull($lead->fresh()->nikah_profile_id, 'report only without --fix');

        $this->artisan('leads:data-check', ['--fix' => true])->assertSuccessful();
        $this->assertSame($profile->id, $lead->fresh()->nikah_profile_id);
        $this->assertSame('verified', $lead->fresh()->status);
        // Check 2 under --fix: the real status from the profile; a link to a
        // deleted profile is cleared.
        $this->assertSame('pending_payment', $wrong->fresh()->status);
        $this->assertNull($dangling->fresh()->nikah_profile_id);
        $this->assertSame('contacted', $dangling->fresh()->status);
        $this->assertSame(0, Lead::where('status', 'verified')->whereNull('nikah_profile_id')->count());
    }

    public function test_hiring_a_counselor_from_the_app_gives_the_lead_its_profile_status(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $counselor = $this->makeUser();
        $counselor->assignRole('matchmaker');
        $profile = $this->makeProfile('verified');
        $member = $profile->user;
        $member->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($member)->postJson('/api/v1/nikah/hire-counselor', ['counselor_id' => $counselor->id])->assertCreated();

        $lead = Lead::where('nikah_profile_id', $profile->id)->firstOrFail();
        $this->assertSame('verified', $lead->status);

        $admin = $this->makeUser();
        $admin->forceFill(['email_verified_at' => now()])->save();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/leads')->assertOk()->assertSee('>Verified</span>', false);
    }

    public function test_closed_is_never_moved_automatically(): void
    {
        $lead = $this->legacyLead('closed', $this->makeProfile('verified')->id);

        $this->artisan('leads:sync-statuses')->assertSuccessful();

        $this->assertSame('closed', $lead->fresh()->status);
    }
}
