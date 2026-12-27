<?php

namespace Tests\Feature;

use App\Models\NikahBlock;
use App\Models\NikahProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// 27 Dec 2026: /api/v1/nikah/browse keeps the ranked order for a few minutes per
// viewer; the page's cards are still loaded fresh.
class NikahBrowseCacheTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    private function makeProfile(string $gender, string $city = 'Lahore'): NikahProfile
    {
        self::$seq++;
        $user = User::create(['name' => 'Browse User '.self::$seq, 'email' => 'browse-'.self::$seq.'@example.test', 'password' => Hash::make('password')]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now(), 'gender' => $gender])->save();
        $profile = NikahProfile::create(['user_id' => $user->id, 'age' => 28, 'city' => $city, 'guardian_name' => 'G', 'guardian_contact' => '03451234567']);
        $profile->forceFill(['is_active' => true, 'verification_status' => 'verified', 'payment_status' => 'confirmed', 'visibility' => 'public', 'last_active_at' => now()->subDays(2)])->save();

        return $profile->fresh();
    }

    private function browse(NikahProfile $viewer, array $query = [])
    {
        return $this->actingAs($viewer->user->fresh())->getJson('/api/v1/nikah/browse?'.http_build_query($query))->assertOk();
    }

    public function test_pages_come_from_one_ranked_list(): void
    {
        $viewer = $this->makeProfile('male');
        for ($i = 0; $i < 10; $i++) {
            $this->makeProfile('female');
        }

        $p1 = $this->browse($viewer)->json();
        $p2 = $this->browse($viewer, ['page' => 2])->json();

        $this->assertCount(9, $p1['profiles']);
        $this->assertTrue($p1['has_more']);
        $this->assertSame(10, $p1['total']);
        $this->assertCount(1, $p2['profiles']);
        $this->assertFalse($p2['has_more']);
        $ids = array_merge(array_column($p1['profiles'], 'id'), array_column($p2['profiles'], 'id'));
        $this->assertCount(10, array_unique($ids));
        $this->assertArrayHasKey('sallaamti_score', $p1['profiles'][0]);
        $this->assertArrayHasKey('match_percentage', $p1['profiles'][0]);
    }

    public function test_the_order_is_reused_but_hidden_and_blocked_profiles_go_at_once(): void
    {
        $viewer = $this->makeProfile('male');
        $hidden = $this->makeProfile('female');
        $blocked = $this->makeProfile('female');
        $this->makeProfile('female');

        $this->assertSame(3, $this->browse($viewer)->json('total'));

        // A brand-new profile waits for the next refresh (cached order)...
        $this->makeProfile('female');
        $this->assertSame(3, $this->browse($viewer)->json('total'));

        // ...but a profile that is hidden now is not shown.
        $hidden->forceFill(['is_active' => false])->save();
        $ids = array_column($this->browse($viewer)->json('profiles'), 'id');
        $this->assertNotContains($hidden->id, $ids);

        // A block changes the cache key, so the list is rebuilt straight away.
        NikahBlock::create(['blocker_profile_id' => $blocked->id, 'blocked_profile_id' => $viewer->id]);
        $res = $this->browse($viewer)->json();
        $this->assertNotContains($blocked->id, array_column($res['profiles'], 'id'));
        $this->assertSame(2, $res['total']);
    }

    public function test_filters_and_own_profile_edits_get_their_own_list(): void
    {
        $viewer = $this->makeProfile('male');
        $this->makeProfile('female', 'Lahore');
        $karachi = $this->makeProfile('female', 'Karachi');

        $this->assertSame(2, $this->browse($viewer)->json('total'));
        $res = $this->browse($viewer, ['city' => 'Karachi'])->json();
        $this->assertSame(1, $res['total']);
        $this->assertSame($karachi->id, $res['profiles'][0]['id']);

        // The activity touch alone keeps the cached list...
        $this->makeProfile('female');
        $viewer->update(['last_active_at' => now()]);
        $this->assertSame(2, $this->browse($viewer)->json('total'));

        // ...an edit to the viewer's own profile rebuilds it.
        $viewer->update(['city' => 'Multan']);
        $this->assertSame(3, $this->browse($viewer)->json('total'));
    }
}
