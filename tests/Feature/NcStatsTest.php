<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\MatchmakingTimelineEvent;
use App\Models\User;
use App\Support\LeadHistoryBackfill;
use App\Support\NcStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 29 Dec 2026: the NC dashboard ("Mera kaam") with Google-Analytics
// style periods (Today, Yesterday, This week, Last week, ...), the same on
// the app and the website, built on the lead status history.
class NcStatsTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    // Tuesday 29 Dec 2026, 10:00 in Pakistan.
    private const TUESDAY_10AM_UTC = '2026-12-29 05:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->travelTo(Carbon::parse(self::TUESDAY_10AM_UTC, 'UTC'));
    }

    private function user(string $role = 'matchmaker'): User
    {
        self::$seq++;
        $user = User::create([
            'name' => ucfirst($role) . ' ' . self::$seq,
            'email' => $role . '-ncs-' . self::$seq . '@example.test',
            'password' => Hash::make('Test-Pass-123'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }

    private function lead(User $nc, array $extra = []): Lead
    {
        return Lead::create(array_merge([
            'name' => 'Client ' . (++self::$seq),
            'phone' => '0345123' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'city' => 'Lahore',
            'gender' => 'male',
            'source' => 'facebook',
            'status' => 'new',
            'assigned_to' => $nc->id,
            'created_by' => $nc->id,
        ], $extra));
    }

    private function metric(array $overview, string $key): array
    {
        return collect($overview['period'])->firstWhere('key', $key);
    }

    public function test_ranges_follow_pakistan_days_and_compare_with_the_period_before(): void
    {
        $today = NcStats::range('today');
        expect($today['from_date'])->toBe('2026-12-29')->and($today['prev_from_date'])->toBe('2026-12-28')
            ->and($today['from']->toDateTimeString())->toBe('2026-12-28 19:00:00');

        $y = NcStats::range('yesterday');
        expect($y['from_date'])->toBe('2026-12-28')->and($y['to_date'])->toBe('2026-12-28')->and($y['prev_from_date'])->toBe('2026-12-27');

        $week = NcStats::range('this_week');
        expect($week['from_date'])->toBe('2026-12-28')->and($week['to_date'])->toBe('2026-12-29')
            ->and($week['prev_from_date'])->toBe('2026-12-21')->and($week['prev_to_date'])->toBe('2026-12-22');

        $last = NcStats::range('last_week');
        expect($last['from_date'])->toBe('2026-12-21')->and($last['to_date'])->toBe('2026-12-27')->and($last['prev_from_date'])->toBe('2026-12-14');

        $month = NcStats::range('last_month');
        expect($month['from_date'])->toBe('2026-11-01')->and($month['to_date'])->toBe('2026-11-30')
            ->and($month['prev_from_date'])->toBe('2026-10-01')->and($month['prev_to_date'])->toBe('2026-10-31');

        $custom = NcStats::range('custom', '2026-12-20', '2027-02-01');
        expect($custom['from_date'])->toBe('2026-12-20')->and($custom['to_date'])->toBe('2026-12-29');
        expect(NcStats::range('nonsense')['key'])->toBe('today');
    }

    public function test_status_changes_are_recorded_with_the_counselor_who_held_the_lead(): void
    {
        $nc = $this->user();
        $lead = $this->lead($nc);
        $this->actingAs($nc);
        $lead->update(['status' => 'reached']);
        $lead->update(['name' => 'Renamed']);
        $lead->update(['status' => 'closed']);

        $rows = LeadStatusChange::where('lead_id', $lead->id)->orderBy('id')->get();
        expect($rows->pluck('to_status')->all())->toBe(['new', 'reached', 'closed'])
            ->and($rows[1]->from_status)->toBe('new')
            // Closing unassigns the lead; the counselor still gets it counted.
            ->and($rows[2]->assigned_to)->toBe($nc->id)
            ->and($lead->fresh()->assigned_to)->toBeNull();
    }

    public function test_the_overview_counts_the_period_and_the_change_from_before(): void
    {
        $nc = $this->user();
        $other = $this->user();
        $this->actingAs($nc);

        $a = $this->lead($nc);
        $a->update(['status' => 'verified']);
        $b = $this->lead($nc);
        $b->update(['status' => 'verified']);
        $this->lead($other)->update(['status' => 'verified']);

        // One verified yesterday.
        $this->travelTo(Carbon::parse(self::TUESDAY_10AM_UTC, 'UTC')->subDay());
        $this->lead($nc)->update(['status' => 'verified']);
        $this->travelBack();
        $this->travelTo(Carbon::parse(self::TUESDAY_10AM_UTC, 'UTC'));

        MatchmakingTimelineEvent::log($a, null, 'contact_call', 'Call');
        MatchmakingTimelineEvent::log($a, null, 'contact_call', 'Call');

        $o = NcStats::overview($nc, NcStats::range('today'));
        $verified = $this->metric($o, 'verified');
        expect($verified['count'])->toBe(2)->and($verified['previous'])->toBe(1)->and($verified['change_percent'])->toBe(100)
            ->and($this->metric($o, 'given')['count'])->toBe(2)
            ->and($this->metric($o, 'called')['count'])->toBe(2)
            ->and($this->metric($o, 'touched')['count'])->toBe(1)
            ->and($o['now']['total'])->toBe(3)
            ->and($o['target']['daily'])->toBe(10);

        $week = NcStats::overview($nc, NcStats::range('this_week'));
        expect($this->metric($week, 'verified')['count'])->toBe(3);
    }

    public function test_the_app_overview_endpoint_and_the_metric_list_filter(): void
    {
        $nc = $this->user();
        $this->actingAs($nc);
        $v = $this->lead($nc);
        $v->update(['status' => 'verified']);
        $this->lead($nc, ['status' => 'contacted']);

        $this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/overview?range=this_week')
            ->assertOk()->assertJsonPath('range.key', 'this_week')->assertJsonPath('now.total', 2)
            ->assertJsonFragment(['key' => 'verified', 'count' => 1]);

        $this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/clients?metric=verified&range=this_week')
            ->assertOk()->assertJsonPath('metric_filter.metric', 'verified')
            ->assertJsonCount(1, 'clients')->assertJsonPath('clients.0.id', $v->id)
            ->assertJsonPath('stats.all', 2)->assertJsonPath('stats.by_status.contacted', 1);

        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['metric' => 'verified', 'range' => 'this_week']))
            ->assertOk()->assertSee($v->name)->assertSee('1 clients');
        $this->actingAs($nc)->get(route('dashboard.matchmaker', ['range' => 'last_week']))
            ->assertOk()->assertSee('Last week')->assertSee('Leads given to you');
    }

    public function test_a_plain_member_cannot_open_the_overview(): void
    {
        $this->actingAs($this->user('member'), 'sanctum')->getJson('/api/v1/matchmaker/overview')->assertForbidden();
    }

    public function test_old_history_is_filled_from_the_timeline_once(): void
    {
        $nc = $this->user();
        $lead = $this->lead($nc, ['status' => 'verified']);
        LeadStatusChange::query()->delete();
        DB::table('leads')->where('id', $lead->id)->update(['status_changed_at' => null, 'assigned_at' => null]);
        MatchmakingTimelineEvent::log($lead, null, 'assignment_changed', 'Given', ['from' => null, 'to' => $nc->id]);
        MatchmakingTimelineEvent::log($lead, null, 'status_changed', 'Status changed from "New" to Contacted.');
        MatchmakingTimelineEvent::log($lead, null, 'status_changed', 'Status changed automatically to Profile · Payment Pending (status refresh).');
        MatchmakingTimelineEvent::log($lead, null, 'status_changed', 'Status changed to Verified.');

        expect(LeadHistoryBackfill::run())->toBe(3);
        expect(LeadStatusChange::where('lead_id', $lead->id)->orderBy('id')->pluck('to_status')->all())
            ->toBe(['reached', 'pending_payment', 'verified'])
            ->and(LeadStatusChange::where('lead_id', $lead->id)->where('assigned_to', $nc->id)->count())->toBe(3)
            ->and($lead->fresh()->status_changed_at)->not->toBeNull()
            ->and($lead->fresh()->assigned_at)->not->toBeNull();

        expect(LeadHistoryBackfill::run())->toBe(0);
    }
}
