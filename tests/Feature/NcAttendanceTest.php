<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\NcActivityEvent;
use App\Models\NcDailySummary;
use App\Models\NcWorkProfile;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\NcInactivityReminder;
use App\Support\NcDaySummary;
use App\Support\NcPresence;
use App\Support\NcWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// Owner, 28 Dec 2026 (developer note, Hissa 1): NC attendance. Online /
// Break / Offline with consent, the office check, auto-Offline, activity
// upload, the day summary and its attendance rules, "Aaj mili / Aaj badli".
class NcAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    // Tuesday 29 Dec 2026, 10:00 in Pakistan.
    private const TUESDAY_10AM_UTC = '2026-12-29 05:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        Notification::fake();
        $this->travelTo(Carbon::parse(self::TUESDAY_10AM_UTC, 'UTC'));
    }

    private function user(string $role = 'matchmaker'): User
    {
        self::$seq++;
        $user = User::create([
            'name' => ucfirst($role) . ' ' . self::$seq,
            'email' => $role . '-nca-' . self::$seq . '@example.test',
            'password' => Hash::make('Test-Pass-123'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }

    private function consented(User $nc, array $extra = []): NcWorkProfile
    {
        $p = NcWork::profile($nc);
        $p->update(array_merge(['consent_at' => now()], $extra));

        return $p;
    }

    private function event(User $nc, string $type, string $utc, array $meta = []): void
    {
        NcActivityEvent::create(['user_id' => $nc->id, 'type' => $type, 'meta' => $meta ?: null, 'happened_at' => Carbon::parse($utc, 'UTC')]);
    }

    private function lead(User $nc, array $extra = []): Lead
    {
        return Lead::create(array_merge([
            'name' => 'Client ' . (++self::$seq),
            'phone' => '0345123' . str_pad((string) self::$seq, 4, '0', STR_PAD_LEFT),
            'city' => 'Lahore',
            'gender' => 'male',
            'source' => 'facebook',
            'status' => 'reached',
            'assigned_to' => $nc->id,
            'created_by' => $nc->id,
        ], $extra));
    }

    public function test_going_online_needs_the_consent_first_and_is_recorded(): void
    {
        $nc = $this->user();

        $this->actingAs($nc)->getJson('/api/v1/matchmaker/presence')
            ->assertOk()->assertJsonPath('state', 'offline')->assertJsonPath('consent_needed', true)
            ->assertJsonPath('nc_type', 'online');

        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'online'])
            ->assertStatus(422)->assertJsonValidationErrors('consent');
        $this->assertSame(0, NcActivityEvent::count());

        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'online', 'consent' => true])
            ->assertOk()->assertJsonPath('state', 'online')->assertJsonPath('consent_needed', false);
        $this->assertNotNull(NcWorkProfile::where('user_id', $nc->id)->value('consent_at'));
        $this->assertSame(['online'], NcActivityEvent::where('user_id', $nc->id)->pluck('type')->all());

        // Members can't reach it.
        $this->actingAs($this->user('member'))->getJson('/api/v1/matchmaker/presence')->assertForbidden();
    }

    public function test_a_break_needs_a_reason_and_being_online(): void
    {
        $nc = $this->user();
        $this->consented($nc);

        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'break', 'reason' => 'namaz'])
            ->assertStatus(422)->assertJsonValidationErrors('state');

        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'online'])->assertOk();
        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'break'])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'break', 'reason' => 'namaz'])
            ->assertOk()->assertJsonPath('state', 'break')->assertJsonPath('break_reason', 'namaz');
        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'online'])->assertOk();
        $this->actingAs($nc)->postJson('/api/v1/matchmaker/presence', ['state' => 'offline'])->assertOk()->assertJsonPath('state', 'offline');

        $this->assertSame(['online', 'break_start', 'break_end', 'offline'],
            NcActivityEvent::where('user_id', $nc->id)->orderBy('id')->pluck('type')->all());
    }

    public function test_an_office_counselor_goes_online_only_at_the_office(): void
    {
        Setting::set('nc_office_lat', '31.5204', 'nc_attendance');
        Setting::set('nc_office_lng', '74.3587', 'nc_attendance');
        $office = $this->user();
        $this->consented($office, ['nc_type' => 'office']);
        $online = $this->user();
        $this->consented($online);

        $this->actingAs($office)->getJson('/api/v1/matchmaker/presence')->assertJsonPath('needs_location', true);
        $this->actingAs($office)->postJson('/api/v1/matchmaker/presence', ['state' => 'online'])
            ->assertStatus(422)->assertJsonValidationErrors('location');
        // About 2 km away.
        $this->actingAs($office)->postJson('/api/v1/matchmaker/presence', ['state' => 'online', 'lat' => 31.5384, 'lng' => 74.3587])
            ->assertStatus(422)->assertJsonValidationErrors('location');
        $this->actingAs($office)->postJson('/api/v1/matchmaker/presence', ['state' => 'online', 'lat' => 31.5205, 'lng' => 74.3588])
            ->assertOk()->assertJsonPath('state', 'online');
        $meta = NcActivityEvent::where('user_id', $office->id)->where('type', 'online')->value('meta');
        $this->assertArrayHasKey('distance_m', $meta);
        $this->assertArrayNotHasKey('lat', $meta);

        // An online NC is never asked for the location.
        $this->actingAs($online)->postJson('/api/v1/matchmaker/presence', ['state' => 'online'])->assertOk();

        // The admin lets the office NC work from outside today.
        $this->actingAs($office)->postJson('/api/v1/matchmaker/presence', ['state' => 'offline'])->assertOk();
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.nc-attendance.allow-outside', $office))->assertSessionHas('status');
        $this->actingAs($office)->postJson('/api/v1/matchmaker/presence', ['state' => 'online'])->assertOk();
    }

    public function test_inactive_online_counselor_is_reminded_then_switched_offline(): void
    {
        $nc = $this->user();
        $this->consented($nc);
        NcPresence::change($nc, 'online');
        $caller = $this->user();
        $this->consented($caller);
        NcPresence::change($caller, 'online');

        $this->travel(20)->minutes();
        $this->assertSame(['reminded' => 0, 'offline' => 0], NcPresence::sweep());

        // The other one pressed Call 25 minutes in: the call is work time.
        $this->travel(5)->minutes();
        NcPresence::callStarted($caller, null);

        $this->travel(6)->minutes(); // 31 minutes with nothing
        $this->assertSame(['reminded' => 1, 'offline' => 0], NcPresence::sweep());
        Notification::assertSentTo($nc, NcInactivityReminder::class);
        Notification::assertNotSentTo($caller, NcInactivityReminder::class);

        $this->travel(3)->minutes();
        $this->assertSame(['reminded' => 0, 'offline' => 0], NcPresence::sweep());
        $this->travel(3)->minutes();
        $this->assertSame(['reminded' => 0, 'offline' => 1], NcPresence::sweep());
        $this->assertSame('offline', NcWorkProfile::where('user_id', $nc->id)->value('presence'));
        $this->assertSame('online', NcWorkProfile::where('user_id', $caller->id)->value('presence'));
        $this->assertTrue(NcActivityEvent::where('user_id', $nc->id)->where('type', 'auto_offline')->exists());

        // The quiet half hour is not counted as work: 0 active minutes.
        $this->assertSame(0, NcDaySummary::compute($nc, NcWork::today())['active_minutes']);
    }

    public function test_using_the_app_keeps_a_counselor_online_but_the_upload_alone_does_not(): void
    {
        $nc = $this->user();
        $this->consented($nc);
        NcPresence::change($nc, 'online');

        $this->travel(10)->minutes();
        $this->actingAs($nc)->postJson('/api/v1/matchmaker/activity/batch', ['events' => [
            ['type' => 'app_background', 'happened_at' => now()->toIso8601String()],
        ]])->assertOk();
        $this->assertTrue(NcWorkProfile::where('user_id', $nc->id)->first()->last_interaction_at->lt(now()->subMinutes(9)));

        $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients')->assertOk();
        $this->assertTrue(NcWorkProfile::where('user_id', $nc->id)->first()->last_interaction_at->gte(now()->subSeconds(5)));
    }

    public function test_activity_upload_keeps_app_events_and_drops_the_rest(): void
    {
        $nc = $this->user();
        $this->consented($nc);
        NcPresence::change($nc, 'online');
        $lead = $this->lead($nc);

        $this->actingAs($nc)->postJson('/api/v1/matchmaker/activity/batch', ['events' => [
            ['type' => 'app_foreground', 'happened_at' => now()->subMinutes(5)->toIso8601String()],
            ['type' => 'lead_opened', 'lead_id' => $lead->id, 'happened_at' => now()->subMinutes(4)->toIso8601String(), 'meta' => ['screen' => 'detail']],
            ['type' => 'online', 'happened_at' => now()->toIso8601String()],          // the server's own
            ['type' => 'app_foreground', 'happened_at' => now()->addHour()->toIso8601String()], // future
            ['type' => 'app_foreground', 'happened_at' => now()->subDays(40)->toIso8601String()], // too old
        ]])->assertOk()->assertJson(['saved' => 2, 'skipped' => 3]);

        $this->assertSame(1, NcActivityEvent::where('user_id', $nc->id)->where('type', 'lead_opened')->where('lead_id', $lead->id)->count());

        $events = array_fill(0, 201, ['type' => 'app_foreground', 'happened_at' => now()->toIso8601String()]);
        $this->actingAs($nc)->postJson('/api/v1/matchmaker/activity/batch', ['events' => $events])
            ->assertStatus(422)->assertJsonValidationErrors('events');
    }

    public function test_the_day_summary_counts_online_break_and_call_time(): void
    {
        $nc = $this->user();
        // 10:00 to 14:30 Pakistan time, with a 30 minute prayer break.
        $this->event($nc, 'online', '2026-12-29 05:00:00');
        $this->event($nc, 'on_call_start', '2026-12-29 05:10:00');
        $this->event($nc, 'app_foreground', '2026-12-29 05:22:00');
        $this->event($nc, 'break_start', '2026-12-29 07:00:00', ['reason' => 'namaz']);
        $this->event($nc, 'break_end', '2026-12-29 07:30:00');
        $this->event($nc, 'offline', '2026-12-29 09:30:00');
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'UTC'));

        $row = NcDaySummary::compute($nc, '2026-12-29');
        $this->assertSame(240, $row['active_minutes']);
        $this->assertSame(30, $row['break_minutes']);
        $this->assertSame(1, $row['break_count']);
        $this->assertSame(12, $row['on_call_minutes']);
        $this->assertSame('2026-12-29 05:00:00', $row['first_online_at']->utc()->format('Y-m-d H:i:s'));
        $this->assertNotNull($row['last_offline_at']);
    }

    public function test_attendance_rules_full_half_absent_and_late(): void
    {
        $min = fn ($active, $touched, $report = null) => NcDaySummary::attendance(
            ['first_online_at' => now(), 'active_minutes' => $active, 'leads_touched' => $touched], $report);

        $this->assertSame('full', $min(240, 10));
        $this->assertSame('half', $min(239, 10));
        $this->assertSame('half', $min(300, 9));
        $this->assertSame('half', $min(120, 0));
        $this->assertSame('absent', $min(119, 50));
        $this->assertSame('absent', NcDaySummary::attendance(['first_online_at' => null, 'active_minutes' => 0, 'leads_touched' => 0], null));

        // Once the day report is required (Hissa 2), no report = half day.
        Setting::set('nc_report_required', '1', 'nc_attendance');
        $this->assertSame('half', $min(300, 20));
        $this->assertSame('full', $min(300, 20, now()));

        // Numbers come from Settings.
        Setting::set('nc_full_minutes', '180', 'nc_attendance');
        $this->assertSame('full', $min(180, 10, now()));

        // Office NC: Online after 10:15 is late; an online NC never is.
        $office = $this->user();
        NcWork::profile($office)->update(['nc_type' => 'office']);
        $this->event($office, 'online', '2026-12-29 05:20:00');
        $home = $this->user();
        $this->event($home, 'online', '2026-12-29 07:00:00');
        $onTime = $this->user();
        NcWork::profile($onTime)->update(['nc_type' => 'office']);
        $this->event($onTime, 'online', '2026-12-29 05:10:00');
        $this->travelTo(Carbon::parse('2026-12-29 10:00:00', 'UTC'));

        $this->assertTrue(NcDaySummary::compute($office, '2026-12-29')['late']);
        $this->assertFalse(NcDaySummary::compute($home, '2026-12-29')['late']);
        $this->assertFalse(NcDaySummary::compute($onTime, '2026-12-29')['late']);
    }

    public function test_leads_given_and_changed_today_show_in_the_today_filters_and_summary(): void
    {
        $nc = $this->user();
        $old = $this->lead($nc);
        $old->forceFill(['assigned_at' => now()->subDays(2), 'status_changed_at' => now()->subDays(2)])->saveQuietly();
        $fresh = $this->lead($nc, ['status' => 'new']);
        $this->assertNotNull($fresh->assigned_at);

        $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients?today=assigned')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('clients.0.id', $fresh->id)
            ->assertJsonPath('stats.today_assigned', 1)->assertJsonPath('stats.today_changed', 0);

        // Status changed today (the first call made it Contacted).
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$fresh->id}/contact", ['action' => 'call'])->assertOk();
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients?today=changed')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('clients.0.id', $fresh->id);

        // Without the filter both show, and older builds see the same shape.
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients')->assertOk()->assertJsonPath('total', 2);

        $today = $this->actingAs($nc)->getJson('/api/v1/matchmaker/today')->assertOk()->json('today');
        $this->assertSame(1, $today['leads_assigned']);
        $this->assertSame(1, $today['calls']);
        $this->assertSame(1, $today['leads_touched']);
        $this->assertSame(['reached' => 1], $today['status_counts']);
        $this->assertSame(10, $today['target']);

        // The web panel has the same chips.
        $this->actingAs($nc)->get(route('matchmaker.clients.index', ['today' => 'assigned']))->assertOk()
            ->assertSee($fresh->name)->assertDontSee($old->name)->assertSee('Given today');
    }

    public function test_a_follow_up_set_by_the_counselor_and_verified_leads_are_counted(): void
    {
        $nc = $this->user();
        $lead = $this->lead($nc);
        $this->actingAs($nc);
        $lead->update(['next_follow_up_at' => now()->addDays(2)]);
        $done = $this->lead($nc);
        $done->update(['status' => 'verified']);

        $row = NcDaySummary::compute($nc, NcWork::today());
        $this->assertSame(1, $row['follow_ups_set']);
        $this->assertSame(1, $row['verified_count']);
    }

    public function test_daily_summary_command_writes_rows_and_keeps_the_admins_change(): void
    {
        $nc = $this->user();
        $trainee = $this->user('matchmaker_trainee');
        $this->event($nc, 'online', '2026-12-29 05:00:00');
        $this->event($nc, 'offline', '2026-12-29 06:00:00');
        $this->travelTo(Carbon::parse('2026-12-29 18:30:00', 'UTC')); // 23:30 in Pakistan

        $this->artisan('nc:daily-summary')->assertSuccessful();
        $row = NcDailySummary::where('user_id', $nc->id)->first();
        $this->assertSame('2026-12-29', $row->date->toDateString());
        $this->assertSame(60, $row->active_minutes);
        $this->assertSame('absent', $row->attendance);
        $this->assertSame('absent', NcDailySummary::where('user_id', $trainee->id)->value('attendance'));

        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.nc-attendance.override', $nc), ['date' => '2026-12-29', 'attendance' => 'leave'])
            ->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.nc-attendance.override', $nc), ['date' => '2026-12-29', 'attendance' => 'leave', 'reason' => 'Approved leave'])
            ->assertSessionHas('status');
        $this->assertSame('leave', $row->fresh()->finalAttendance());
        $this->assertTrue(NcActivityEvent::where('user_id', $nc->id)->where('type', 'attendance_override')->exists());

        $this->artisan('nc:daily-summary', ['--date' => '2026-12-29'])->assertSuccessful();
        $this->assertSame('leave', $row->fresh()->finalAttendance());
        $this->assertSame('absent', $row->fresh()->attendance);

        // Sunday is a day off by default: no row unless they worked.
        $this->travelTo(Carbon::parse('2027-01-03 18:30:00', 'UTC'));
        $this->artisan('nc:daily-summary')->assertSuccessful();
        $this->assertSame(0, NcDailySummary::whereDate('date', '2027-01-03')->count());

        // Plain counselors can't reach the admin page.
        $this->actingAs($nc)->get(route('admin.nc-attendance.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.nc-attendance.index', ['date' => '2026-12-29']))->assertOk()->assertSee($nc->name)->assertSee('Leave');
    }

    public function test_opening_a_client_counts_as_touched_once_per_ten_minutes(): void
    {
        $nc = $this->user();
        $lead = $this->lead($nc);

        $this->actingAs($nc)->getJson("/api/v1/matchmaker/clients/{$lead->id}")->assertOk();
        $this->actingAs($nc)->getJson("/api/v1/matchmaker/clients/{$lead->id}")->assertOk();
        $this->assertSame(1, NcActivityEvent::where('type', 'lead_opened')->where('lead_id', $lead->id)->count());

        $this->travel(11)->minutes();
        $this->actingAs($nc)->get(route('matchmaker.clients.show', $lead))->assertOk();
        $this->assertSame(2, NcActivityEvent::where('type', 'lead_opened')->count());
        $this->assertSame(1, NcDaySummary::compute($nc, NcWork::today())['leads_touched']);
    }

    public function test_prune_deletes_old_activity_only(): void
    {
        $nc = $this->user();
        $this->event($nc, 'app_foreground', now()->subDays(31)->toDateTimeString());
        $this->event($nc, 'app_foreground', now()->subDays(5)->toDateTimeString());

        $this->artisan('nc:prune-activity')->assertSuccessful();
        $this->assertSame(1, NcActivityEvent::count());
    }

    public function test_admin_saves_rules_and_work_details_with_checks(): void
    {
        $admin = $this->user('admin');
        $nc = $this->user();
        $rules = [
            'nc_daily_target' => 12, 'nc_default_shift_start' => '09:00', 'nc_default_shift_end' => '17:00',
            'nc_default_work_days' => [1, 2, 3, 4, 5], 'nc_auto_offline_minutes' => 30, 'nc_auto_offline_grace_minutes' => 5,
            'nc_on_call_max_minutes' => 30, 'nc_full_minutes' => 240, 'nc_half_minutes' => 300, 'nc_full_min_leads' => 10,
            'nc_late_grace_minutes' => 15, 'nc_activity_retention_days' => 30, 'nc_office_radius_m' => 200,
        ];
        $this->actingAs($admin)->post(route('admin.nc-attendance.rules'), $rules)->assertSessionHasErrors('nc_half_minutes');
        $this->actingAs($admin)->post(route('admin.nc-attendance.rules'), ['nc_half_minutes' => 120] + $rules)->assertSessionHas('status');
        $this->assertSame(12, NcWork::int('nc_daily_target'));
        $this->assertSame([1, 2, 3, 4, 5], NcWork::workDays(null));

        $this->actingAs($admin)->post(route('admin.nc-attendance.profile', $nc), ['nc_type' => 'office', 'shift_start' => '11:00', 'shift_end' => '10:00'])
            ->assertSessionHasErrors('shift_end');
        $this->actingAs($admin)->post(route('admin.nc-attendance.profile', $nc), ['nc_type' => 'office', 'shift_start' => '11:00', 'shift_end' => '18:00', 'daily_target' => 8, 'work_days' => [1, 3, 5]])
            ->assertSessionHas('status');
        $p = NcWorkProfile::where('user_id', $nc->id)->first();
        $this->assertSame('office', NcWork::type($nc, $p));
        $this->assertSame(8, NcWork::target($p));
        $this->assertSame('1,3,5', $p->work_days);
    }

    public function test_web_panel_shows_the_presence_bar_and_its_endpoints_work(): void
    {
        $nc = $this->user();
        $this->actingAs($nc)->get(route('matchmaker.clients.index'))->assertOk()->assertSee('ncPresenceBar', false);
        $this->actingAs($nc)->postJson(route('matchmaker.presence.update'), ['state' => 'online', 'consent' => true])
            ->assertOk()->assertJsonPath('state', 'online');
    }
}
