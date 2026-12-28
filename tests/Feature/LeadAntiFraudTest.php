<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadCloseRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// Owner, 25 Dec 2026: "ma chahta hon NC koi fraud na kar paye". A counselor
// can't change the client's office details, can't close a lead without the
// admin's approval, gets 3 follow-ups at most 30 days apart, and every
// Call / WhatsApp tap is logged (App\Support\LeadGuard, LeadIdentityLock).
class LeadAntiFraudTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        Notification::fake();
    }

    private function user(string $role): User
    {
        self::$seq++;
        $user = User::create([
            'name' => ucfirst($role) . ' ' . self::$seq,
            'email' => $role . '-af-' . self::$seq . '@example.test',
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
            'phone' => '03451234567',
            'city' => 'Lahore',
            'gender' => 'male',
            'source' => 'facebook',
            'status' => 'reached',
            'assigned_to' => $nc->id,
            'created_by' => $nc->id,
        ], $extra));
    }

    public function test_counselor_cannot_change_the_office_details_but_can_fill_empty_ones(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc, ['email' => null]);

        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['phone' => '03009998877'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['name' => 'Someone Else'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->assertSame('03451234567', $lead->fresh()->phone);

        // Same number in another spelling is not a change; an empty email can be added.
        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['phone' => '+92 345 1234567', 'email' => 'client@example.test'])
            ->assertOk();
        $this->assertSame('03451234567', $lead->fresh()->phone);
        $this->assertSame('client@example.test', $lead->fresh()->email);
        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $lead->id, 'event_type' => 'details_changed']);

        $detail = $this->actingAs($nc)->getJson("/api/v1/matchmaker/clients/{$lead->id}")->assertOk();
        $this->assertContains('phone', $detail->json('client.locked_fields') ?? $detail->json('locked_fields'));
        $this->assertSame('0345•••4567', $detail->json('client.phone_display') ?? $detail->json('phone_display'));
    }

    public function test_admin_can_still_correct_the_details(): void
    {
        $nc = $this->user('matchmaker');
        $admin = $this->user('admin');
        $lead = $this->lead($nc);

        $this->actingAs($admin);
        [$validated, $changes] = \App\Support\LeadIdentityLock::apply($lead, ['phone' => '03009998877', 'name' => $lead->name]);
        $this->assertSame(['phone' => '03009998877'], $validated);
        $this->assertArrayHasKey('phone', $changes);

        // A counselor gets a refusal for the same change.
        $this->actingAs($nc);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Support\LeadIdentityLock::apply($lead, ['phone' => '03009998877']);
    }

    public function test_counselor_close_becomes_a_request_the_admin_decides(): void
    {
        $nc = $this->user('matchmaker');
        $admin = $this->user('admin');
        $lead = $this->lead($nc, ['next_follow_up_at' => now()->addDay()]);

        // A reason is required (web, or app build 28+).
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'closed'])
            ->assertStatus(422)->assertJsonValidationErrors('close_reason');

        // Owner, 29 Dec 2026: Not Interested is no longer a status; an older
        // app build that still sends it asks to close, with it as the reason.
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'not_interested', 'close_reason' => 'Family found a match elsewhere'])
            ->assertOk()->assertJsonPath('close_requested', true);
        $this->assertSame('reached', $lead->fresh()->status);

        $request = LeadCloseRequest::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame('pending', $request->state);

        // The counselor cannot approve it.
        $this->actingAs($nc)->post(route('admin.leads.close-requests.approve', $request))->assertStatus(403);

        $this->actingAs($admin)->post(route('admin.leads.close-requests.approve', $request))->assertRedirect();
        $this->assertSame('closed', $request->to_status);
        $this->assertSame('Not Interested: Family found a match elsewhere', $request->reason);
        $this->assertSame('closed', $lead->fresh()->status);
        $this->assertSame('approved', $request->fresh()->state);
        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $lead->id, 'event_type' => 'close_approved']);
    }

    // Owner, 27 Dec 2026: a closed lead leaves the counselor's list on the
    // website and in the NC app, and goes back to unassigned.
    public function test_approved_close_unassigns_the_lead_and_hides_it_from_the_counselor(): void
    {
        $nc = $this->user('matchmaker');
        $admin = $this->user('admin');
        $lead = $this->lead($nc, ['name' => 'Hidden After Close']);

        // While the admin decides, the counselor still sees it.
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'closed', 'close_reason' => 'Client stopped answering'])
            ->assertOk()->assertJsonPath('close_requested', true);
        $this->assertSame($nc->id, (int) $lead->fresh()->assigned_to);
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients')->assertOk()->assertSee('Hidden After Close');

        $request = LeadCloseRequest::where('lead_id', $lead->id)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.leads.close-requests.approve', $request))->assertRedirect();

        $fresh = $lead->fresh();
        $this->assertSame('closed', $fresh->status);
        $this->assertNull($fresh->assigned_to);
        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $lead->id, 'event_type' => 'assignment_changed']);

        // Gone from the NC app and the website list; its page is closed to them.
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients')->assertOk()->assertDontSee('Hidden After Close');
        $this->actingAs($nc)->get(route('matchmaker.clients.index'))->assertOk()->assertDontSee('Hidden After Close');
        $this->actingAs($nc)->getJson("/api/v1/matchmaker/clients/{$lead->id}")->assertForbidden();
    }

    public function test_admin_closing_a_lead_directly_also_unassigns_it(): void
    {
        $nc = $this->user('matchmaker');
        $this->user('admin');
        $lead = $this->lead($nc);

        $lead->update(['status' => 'number_not_valid']);
        $this->assertNull($lead->fresh()->assigned_to);

        // A lead that is open again can be handed to a counselor as before.
        $lead->update(['status' => 'reached', 'assigned_to' => $nc->id]);
        $this->assertSame($nc->id, (int) $lead->fresh()->assigned_to);
    }

    public function test_release_closed_command_frees_leads_closed_before(): void
    {
        $nc = $this->user('matchmaker');
        $open = $this->lead($nc);
        $old = $this->lead($nc);
        // Closed before the rule: written straight to the table.
        \Illuminate\Support\Facades\DB::table('leads')->where('id', $old->id)->update(['status' => 'not_interested']);

        $this->artisan('leads:release-closed', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame($nc->id, (int) $old->fresh()->assigned_to);

        $this->artisan('leads:release-closed')->assertSuccessful();
        $this->assertNull($old->fresh()->assigned_to);
        $this->assertSame($nc->id, (int) $open->fresh()->assigned_to);
    }

    // Owner, 27 Dec 2026: the client of a closed lead gets back in touch with
    // the counselor; they add the number again from the app or website.
    public function test_counselor_who_held_a_closed_lead_gets_it_back_by_adding_the_number(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc, ['name' => 'Came Back', 'phone' => '03451112223']);
        $lead->update(['status' => 'closed']);
        $this->assertNull($lead->fresh()->assigned_to);

        $this->actingAs($nc)->postJson('/api/v1/matchmaker/clients', ['name' => 'Came Back', 'phone' => '+92 345 1112223', 'source' => 'whatsapp', 'notes' => 'Called again after 2 months'])
            ->assertOk()->assertJsonPath("reopened", true)->assertJsonPath("client.id", $lead->id);

        $fresh = $lead->fresh();
        $this->assertSame('reached', $fresh->status);
        $this->assertSame($nc->id, (int) $fresh->assigned_to);
        $this->assertNotNull($fresh->next_follow_up_at);
        $this->assertSame(1, Lead::where('phone', 'like', '%1112223')->count());
        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $lead->id, 'event_type' => 'lead_reopened']);
        $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients')->assertSee('Came Back');
    }

    public function test_website_add_client_reopens_for_the_same_counselor(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc, ['phone' => '03451112224']);
        $lead->update(['status' => 'not_interested']);

        $this->actingAs($nc)->post(route('matchmaker.clients.store'), ['name' => 'Again', 'phone' => '03451112224', 'source' => 'phone'])
            ->assertRedirect(route('matchmaker.clients.show', $lead));
        $this->assertSame($nc->id, (int) $lead->fresh()->assigned_to);
    }

    public function test_another_counselor_adding_a_closed_lead_asks_the_admin(): void
    {
        $first = $this->user('matchmaker');
        $other = $this->user('matchmaker');
        $admin = $this->user('admin');
        $lead = $this->lead($first, ['phone' => '03451112225']);
        $lead->update(['status' => 'closed']);

        $this->actingAs($other)->postJson('/api/v1/matchmaker/clients', ['name' => 'X', 'phone' => '03451112225', 'source' => 'whatsapp'])
            ->assertStatus(422)->assertJsonValidationErrors(['phone', 'reopen_requested']);
        $this->assertNull($lead->fresh()->assigned_to);
        $request = \App\Models\LeadReopenRequest::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame('pending', $request->state);
        $this->assertSame($other->id, (int) $request->requested_by);

        // Asking twice keeps one request.
        $this->actingAs($other)->postJson('/api/v1/matchmaker/clients', ['name' => 'X', 'phone' => '03451112225', 'source' => 'whatsapp'])->assertStatus(422);
        $this->assertSame(1, \App\Models\LeadReopenRequest::where('lead_id', $lead->id)->count());

        $this->actingAs($admin)->get(route('admin.leads.close-requests.index'))->assertOk()->assertSee('Reopen requests');
        $this->actingAs($other)->post(route('admin.leads.reopen-requests.approve', $request))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.leads.reopen-requests.approve', $request))->assertRedirect();
        $this->assertSame('approved', $request->fresh()->state);
        $this->assertSame($other->id, (int) $lead->fresh()->assigned_to);
        $this->assertSame('reached', $lead->fresh()->status);
    }

    public function test_reopen_request_can_be_rejected_and_an_open_lead_is_still_a_duplicate(): void
    {
        $first = $this->user('matchmaker');
        $other = $this->user('matchmaker');
        $admin = $this->user('admin');
        $closed = $this->lead($first, ['phone' => '03451112226']);
        $closed->update(['status' => 'closed']);
        $open = $this->lead($first, ['phone' => '03451112227']);

        $this->actingAs($other)->postJson('/api/v1/matchmaker/clients', ['name' => 'X', 'phone' => '03451112226', 'source' => 'phone'])->assertStatus(422);
        $request = \App\Models\LeadReopenRequest::where('lead_id', $closed->id)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.leads.reopen-requests.reject', $request), ['review_note' => 'Client asked not to be called'])->assertRedirect();
        $this->assertSame('rejected', $request->fresh()->state);
        $this->assertNull($closed->fresh()->assigned_to);

        // An open lead: no request, the plain duplicate message.
        $this->actingAs($other)->postJson('/api/v1/matchmaker/clients', ['name' => 'Y', 'phone' => '03451112227', 'source' => 'phone'])->assertStatus(422);
        $this->assertSame(0, \App\Models\LeadReopenRequest::where('lead_id', $open->id)->count());
        $this->assertSame($first->id, (int) $open->fresh()->assigned_to);
    }

    // Owner, 28 Dec 2026: the counselor sees their reopen requests and hears the answer.
    public function test_counselor_sees_their_reopen_requests_and_is_told_the_answer(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $first = $this->user('matchmaker');
        $other = $this->user('matchmaker');
        $admin = $this->user('admin');
        $a = $this->lead($first, ['phone' => '03451112228']);
        $a->update(['status' => 'closed']);
        $b = $this->lead($first, ['phone' => '03451112229']);
        $b->update(['status' => 'closed']);

        $this->actingAs($other)->postJson('/api/v1/matchmaker/clients', ['name' => 'X', 'phone' => '03451112228', 'source' => 'phone'])->assertStatus(422);
        $this->actingAs($other)->postJson('/api/v1/matchmaker/clients', ['name' => 'Y', 'phone' => '03451112229', 'source' => 'phone'])->assertStatus(422);

        $this->actingAs($other)->getJson('/api/v1/matchmaker/reopen-requests')->assertOk()
            ->assertJsonCount(2, 'requests')->assertJsonPath('pending_count', 2)
            ->assertJsonPath('requests.0.state', 'pending')
            ->assertJsonPath('requests.0.phone_display', \App\Support\LeadGuard::maskPhone('03451112229'));
        // Only my own requests.
        $this->actingAs($first)->getJson('/api/v1/matchmaker/reopen-requests')->assertOk()->assertJsonCount(0, 'requests');
        $this->actingAs($other)->get(route('matchmaker.reopen-requests'))->assertOk()->assertSee('#' . $a->id)->assertSee('#' . $b->id);

        $ra = \App\Models\LeadReopenRequest::where('lead_id', $a->id)->firstOrFail();
        $rb = \App\Models\LeadReopenRequest::where('lead_id', $b->id)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.leads.reopen-requests.approve', $ra))->assertRedirect();
        $this->actingAs($admin)->post(route('admin.leads.reopen-requests.reject', $rb), ['review_note' => 'Client asked not to be called'])->assertRedirect();

        \Illuminate\Support\Facades\Notification::assertSentTo($other, \App\Notifications\LeadReopenDecided::class, 2);
        $sent = \Illuminate\Support\Facades\Notification::sent($other, \App\Notifications\LeadReopenDecided::class);
        $payloads = $sent->map(fn ($n) => $n->toArray($other))->keyBy('state');
        $this->assertSame($a->id, $payloads['approved']['lead_id']);
        $this->assertStringContainsString('open again', $payloads['approved']['message']);
        $this->assertStringContainsString('Client asked not to be called', $payloads['rejected']['message']);
        $this->assertSame('nikah_counselor', $sent->first()->toFcm($other)['app']);

        $res = $this->actingAs($other)->getJson('/api/v1/matchmaker/reopen-requests')->assertOk()->json('requests');
        $byLead = collect($res)->keyBy('lead_id');
        $this->assertTrue($byLead[$a->id]['can_open']);
        $this->assertFalse($byLead[$b->id]['can_open']);
        $this->assertSame('Client asked not to be called', $byLead[$b->id]['review_note']);
    }

    public function test_old_app_build_without_reason_still_only_requests(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);

        $this->actingAs($nc)->withHeader('X-App-Build', '27')
            ->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'closed'])
            ->assertOk()->assertJsonPath('close_requested', true);
        $this->assertSame('reached', $lead->fresh()->status);
        $this->assertDatabaseHas('lead_close_requests', ['lead_id' => $lead->id, 'state' => 'pending']);
    }

    public function test_rejecting_keeps_the_lead_open_and_needs_a_note(): void
    {
        $nc = $this->user('matchmaker');
        $admin = $this->user('admin');
        $lead = $this->lead($nc, ['follow_up_count' => 3]);
        $request = LeadCloseRequest::create(['lead_id' => $lead->id, 'requested_by' => $nc->id, 'from_status' => 'reached', 'to_status' => 'closed', 'reason' => 'Not picking up the phone', 'state' => 'pending']);

        $this->actingAs($admin)->post(route('admin.leads.close-requests.reject', $request), [])->assertSessionHasErrors('review_note');
        $this->actingAs($admin)->post(route('admin.leads.close-requests.reject', $request), ['review_note' => 'I spoke to them, call again'])->assertRedirect();

        $lead->refresh();
        $this->assertSame('reached', $lead->status);
        $this->assertSame(0, (int) $lead->follow_up_count);
        $this->assertNotNull($lead->next_follow_up_at);
        $this->assertSame('rejected', $request->fresh()->state);
    }

    public function test_three_follow_ups_then_a_close_request(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);

        for ($i = 1; $i <= 3; $i++) {
            $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'contacted', 'next_follow_up_at' => now()->addDays($i)->toDateString()])
                ->assertOk();
        }
        $this->assertSame(3, (int) $lead->fresh()->follow_up_count);

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'contacted', 'next_follow_up_at' => now()->addDays(5)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('next_follow_up_at');
        $this->assertDatabaseHas('lead_close_requests', ['lead_id' => $lead->id, 'state' => 'pending', 'to_status' => 'closed']);

        // Moving forward resets the count.
        $lead->update(['status' => 'account_registered']);
        $this->assertSame(0, (int) $lead->fresh()->follow_up_count);
    }

    public function test_next_call_at_most_30_days_ahead(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'contacted', 'next_follow_up_at' => now()->addDays(45)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('next_follow_up_at');
    }

    public function test_call_and_whatsapp_taps_are_logged_and_new_becomes_contacted(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc, ['status' => 'new']);

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/contact", ['action' => 'call'])->assertOk();
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/contact", ['action' => 'call'])->assertOk();
        $this->actingAs($nc)->post(route('matchmaker.clients.contact', $lead), ['action' => 'whatsapp'])->assertOk();

        $this->assertSame('reached', $lead->fresh()->status);
        $this->assertSame(1, \App\Models\MatchmakingTimelineEvent::where('lead_id', $lead->id)->where('event_type', 'contact_call')->where('matchmaker_id', $nc->id)->count());
        $this->assertSame(1, \App\Models\MatchmakingTimelineEvent::where('lead_id', $lead->id)->where('event_type', 'contact_whatsapp')->count());

        // Someone else's client: refused.
        $other = $this->user('matchmaker');
        $this->actingAs($other)->postJson("/api/v1/matchmaker/clients/{$lead->id}/contact", ['action' => 'call'])->assertForbidden();
    }

    // Owner, 27 Dec 2026: from the admin dashboard too, and copying counts.
    public function test_admin_call_whatsapp_or_copy_makes_a_new_lead_contacted(): void
    {
        $nc = $this->user('matchmaker');
        $admin = $this->user('admin');
        $lead = $this->lead($nc, ['status' => 'new']);

        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee(str_replace('/', '\/', route('admin.leads.contact', $lead)), false);
        $this->actingAs($admin)->get(route('admin.leads.index'))->assertOk()
            ->assertSee(str_replace('/', '\/', route('admin.leads.contact', $lead)), false);

        $this->actingAs($admin)->postJson(route('admin.leads.contact', $lead), ['action' => 'copy'])
            ->assertOk()->assertJson(['status' => 'reached']);
        $this->assertSame('reached', $lead->fresh()->status);
        $this->assertSame(1, \App\Models\MatchmakingTimelineEvent::where('lead_id', $lead->id)->where('event_type', 'contact_copy')->where('matchmaker_id', $admin->id)->count());

        // A later status is never pulled back to Contacted.
        $lead->update(['status' => 'account_registered']);
        $this->actingAs($admin)->postJson(route('admin.leads.contact', $lead), ['action' => 'whatsapp'])->assertOk();
        $this->assertSame('account_registered', $lead->fresh()->status);

        $this->actingAs($admin)->postJson(route('admin.leads.contact', $lead), ['action' => 'sms'])->assertStatus(422);
        // A plain counselor has no way in through the admin route.
        $this->actingAs($nc)->postJson(route('admin.leads.contact', $lead), ['action' => 'call'])->assertStatus(403);
    }

    public function test_counselor_cannot_add_a_duplicate_lead_with_a_respelled_number(): void
    {
        $nc = $this->user('matchmaker');
        $this->lead($nc);

        $this->actingAs($nc)->postJson('/api/v1/matchmaker/clients', ['name' => 'Copy', 'phone' => '+92-345-1234567', 'source' => 'manual'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_counselor_cannot_link_a_strangers_profile(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);
        $stranger = $this->user('member');
        $stranger->forceFill(['phone' => '03119876543'])->save();
        $profile = \App\Models\NikahProfile::create(['user_id' => $stranger->id, 'age' => 27, 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03119876543']);

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/link-profile", ['nikah_profile_id' => $profile->id])
            ->assertStatus(422);
        $this->assertNull($lead->fresh()->nikah_profile_id);
    }

    public function test_nc_panel_masks_the_number_and_admin_profile_shows_activity(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);

        $this->actingAs($nc)->get(route('matchmaker.clients.show', $lead))
            ->assertOk()->assertSee('0345•••4567')->assertDontSeeText('03451234567');

        $this->actingAs($nc)->post(route('matchmaker.clients.contact', $lead), ['action' => 'call'])->assertOk();
        $closeRequest = LeadCloseRequest::create(['lead_id' => $lead->id, 'requested_by' => $nc->id, 'from_status' => 'reached', 'to_status' => 'closed', 'reason' => 'Number switched off for a week', 'state' => 'pending']);

        $application = \App\Models\MatchmakerApplication::create([
            'user_id' => $nc->id, 'full_name' => $nc->name, 'guardian_name' => 'G', 'mobile_number' => '03000000001', 'gender' => 'female',
            'age' => 30, 'marital_status' => 'married', 'qualification' => 'bachelors', 'selfie_photo' => 'test/selfie.jpg',
            'status' => 'certified', 'level' => 'nikah_counselor',
        ]);
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('admin.matchmaker-applications.show', $application))
            ->assertOk()->assertSee('Latest actions')->assertSee('Called the client.');

        $this->actingAs($admin)->get(route('admin.leads.close-requests.index'))
            ->assertOk()->assertSee('Number switched off for a week');
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Review close requests');
    }

    public function test_daily_reminder_tells_each_counselor_what_is_waiting(): void
    {
        $busy = $this->user('matchmaker');
        $idle = $this->user('matchmaker');
        $this->lead($busy, ['status' => 'contacted', 'next_follow_up_at' => now()->subDay()]);
        $this->lead($busy, ['status' => 'new']);
        $this->lead($busy, ['status' => 'contacted', 'follow_up_count' => 2, 'next_follow_up_at' => now()->addDays(3)]);
        $this->lead($idle, ['status' => 'closed']);

        $this->artisan('leads:remind-counselors')->assertSuccessful();

        Notification::assertSentTo($busy, \App\Notifications\CounselorLeadsReminder::class,
            fn ($n) => $n->counts === ['due' => 1, 'new' => 1, 'last_chance' => 1, 'rejected' => 0]);
        Notification::assertNotSentTo($idle, \App\Notifications\CounselorLeadsReminder::class);
    }

    public function test_staff_cannot_hand_a_lead_on_and_then_close_it(): void
    {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'leads.manage', 'guard_name' => 'web']);
        $staff = $this->user('manager');
        $staff->givePermissionTo('leads.manage');
        $otherStaff = $this->user('manager');
        $otherStaff->givePermissionTo('leads.manage');
        $nc = $this->user('matchmaker');
        $admin = $this->user('admin');

        $lead = $this->lead($nc, ['assigned_to' => $staff->id, 'created_by' => $admin->id]);
        $this->assertFalse(\App\Support\LeadGuard::trusted($lead, $staff));

        // Staff hands it to the counselor...
        $this->actingAs($staff);
        $lead->update(['assigned_to' => $nc->id]);
        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $lead->id, 'event_type' => 'assignment_changed', 'matchmaker_id' => $staff->id]);

        // ...but it is still "their own" lead: a close needs the admin.
        $this->assertFalse(\App\Support\LeadGuard::trusted($lead->fresh(), $staff));
        // Staff who never held it can still decide.
        $this->assertTrue(\App\Support\LeadGuard::trusted($lead->fresh(), $otherStaff));
    }

    public function test_no_account_created_or_payment_pending_without_a_profile(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'pending_payment', 'next_follow_up_at' => now()->addDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['status' => 'account_registered'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($nc)->post(route('matchmaker.clients.quick-update', $lead), ['status' => 'account_registered', 'next_follow_up_at' => now()->addDay()->toDateString()])
            ->assertSessionHasErrorsIn('quick_' . $lead->id, 'status');
        $this->assertSame('reached', $lead->fresh()->status);

        // A lead that already had it keeps saving; follow-up limit is not shown then.
        $stuck = $this->lead($nc, ['phone' => '923151234844', 'status' => 'pending_payment']);
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$stuck->id}/quick-update", ['status' => 'pending_payment', 'next_follow_up_at' => now()->addDay()->toDateString()])
            ->assertOk()
            ->assertJsonPath('client.follow_up_limit', null)
            ->assertJsonPath('client.phone_display', '0315•••4844');
    }

    public function test_counselor_registers_the_client_only_with_the_leads_own_number(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile", ['identifier' => '03009998877', 'gender' => 'male'])
            ->assertStatus(422);
        $this->assertFalse(\App\Support\LeadGuard::registrationRefusal($lead, '+92 345 1234567', false) !== null);
        $this->assertNull(\App\Support\LeadGuard::registrationRefusal($lead, 'client@example.test', true));
    }

    public function test_guardian_number_cannot_be_changed_by_a_counselor(): void
    {
        $nc = $this->user('matchmaker');
        $client = $this->user('member');
        $profile = \App\Models\NikahProfile::create(['user_id' => $client->id, 'age' => 27, 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03001234567']);
        $lead = $this->lead($nc, ['nikah_profile_id' => $profile->id]);

        $this->actingAs($nc);
        $this->assertNotNull(\App\Support\LeadGuard::guardianContactRefusal($lead, $profile, '03119999999'));
        $this->assertNull(\App\Support\LeadGuard::guardianContactRefusal($lead, $profile, '+923001234567'));

        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/profile", ['guardian_contact' => '03119999999'])
            ->assertStatus(422)->assertJsonValidationErrors('guardian_contact');
        $this->assertSame('03001234567', $profile->fresh()->guardian_contact);
    }

    public function test_counselor_can_only_add_to_the_office_notes(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc, ['notes' => 'Meta lead form: city Lahore, for son']);

        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['notes' => 'Client not interested'])
            ->assertStatus(422)->assertJsonValidationErrors('notes');
        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['notes' => null])
            ->assertStatus(422)->assertJsonValidationErrors('notes');
        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['notes' => "Meta lead form: city Lahore, for son\nCalled, wants a doctor"])
            ->assertOk();
        $this->assertStringContainsString('wants a doctor', $lead->fresh()->notes);
    }

    public function test_web_panel_close_goes_to_the_admin(): void
    {
        $nc = $this->user('matchmaker');
        $lead = $this->lead($nc);

        $this->actingAs($nc)->post(route('matchmaker.clients.quick-update', $lead), ['quick_lead_id' => $lead->id, 'status' => 'closed'])
            ->assertSessionHasErrors('close_reason', null, 'quick_' . $lead->id);

        $this->actingAs($nc)->post(route('matchmaker.clients.quick-update', $lead), ['quick_lead_id' => $lead->id, 'status' => 'number_not_valid', 'close_reason' => 'Number belongs to someone else'])
            ->assertRedirect();
        $this->assertSame('reached', $lead->fresh()->status);
        $this->assertDatabaseHas('lead_close_requests', ['lead_id' => $lead->id, 'to_status' => 'closed', 'reason' => 'Wrong Number: Number belongs to someone else', 'state' => 'pending']);

        $this->actingAs($nc)->get(route('matchmaker.clients.index'))->assertOk()->assertSee('Close request waiting for the admin');
    }
}
