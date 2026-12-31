<?php

use App\Models\Lead;
use App\Models\LeadCloseRequest;
use App\Models\MatchmakingTimelineEvent;
use App\Models\User;
use App\Notifications\LeadsBatchAssigned;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;

// Owner, 30 Dec 2026: No WhatsApp leads, closed ones too, sit in one queue;
// the admin gives them to a new CR / NC.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function nwUser(string $role): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->assignRole($role);

    return $user;
}

function nwLead(string $name, string $status, ?User $nc = null): Lead
{
    $lead = Lead::create(['name' => $name, 'phone' => '0300999' . random_int(1000, 9999), 'assigned_to' => $nc?->id]);
    if ($status !== 'new') {
        $lead->update(['status' => $status]);
    }

    return $lead->fresh();
}

test('the queue holds No WhatsApp leads and closed leads that were No WhatsApp, not other closed ones', function () {
    $nc = nwUser('matchmaker');
    $now = nwLead('Open NoWA', 'no_whatsapp', $nc);
    // Owner, 31 Dec 2026: only a plain counselor's close counts.
    $this->actingAs($nc);

    $wasNoWa = nwLead('Closed after NoWA', 'no_whatsapp', $nc);
    $wasNoWa->update(['status' => 'closed']);

    $reasoned = nwLead('Closed with reason', 'reached', $nc);
    LeadCloseRequest::create(['lead_id' => $reasoned->id, 'requested_by' => $nc->id, 'from_status' => 'reached', 'to_status' => 'closed', 'reason' => 'Number has no whatsapp at all', 'state' => 'approved']);
    $reasoned->update(['status' => 'closed']);

    // Before the status history existed: only the timeline line.
    $old = nwLead('Old closed', 'closed');
    \App\Models\LeadStatusChange::where('lead_id', $old->id)->delete();
    MatchmakingTimelineEvent::log($old, null, 'status_changed', 'Status changed to No WhatsApp.');

    $other = nwLead('Closed other', 'reached', $nc);
    $other->update(['status' => 'closed']);

    // Closed by the admin or a CR: closed for good, never in the queue.
    $admin = nwUser('admin');
    $this->actingAs($admin);
    $byAdmin = nwLead('Admin closed NoWA', 'no_whatsapp', $nc);
    $byAdmin->update(['status' => 'closed']);
    $csrRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Csr', 'guard_name' => 'web']);
    \App\Support\PermissionCatalog::ensureSeeded();
    $csrRole->givePermissionTo('verification-fee.manage');
    $csr = nwUser('matchmaker');
    $csr->assignRole($csrRole);
    $this->actingAs($csr);
    $byCsr = nwLead('CR closed NoWA', 'no_whatsapp', $csr);
    $byCsr->update(['status' => 'closed']);
    expect($byAdmin->fresh()->closed_by)->toBe($admin->id)->and($wasNoWa->fresh()->closed_by)->toBe($nc->id);

    $all = \App\Support\NoWhatsappQueue::query('all')->pluck('id');
    expect($all)->toContain($now->id, $wasNoWa->id, $reasoned->id, $old->id)->not->toContain($other->id)->not->toContain($byAdmin->id)->not->toContain($byCsr->id)
        ->and(\App\Support\NoWhatsappQueue::query('closed')->pluck('id'))->not->toContain($now->id)
        ->and(\App\Support\NoWhatsappQueue::query('open')->pluck('id')->all())->toBe([$now->id])
        ->and(\App\Support\NoWhatsappQueue::waitingCount())->toBe(3);
});

test('admin sees the queue page and gives closed No WhatsApp leads to a new counselor', function () {
    $admin = nwUser('admin');
    $oldNc = nwUser('matchmaker');
    $newNc = nwUser('matchmaker');
    $lead = nwLead('Closed NoWA', 'no_whatsapp', $oldNc);
    $this->actingAs($oldNc);
    $lead->update(['status' => 'closed']);
    expect($lead->fresh()->assigned_to)->toBeNull()
        ->and($lead->fresh()->holderLabel())->toBe('Unassigned · was ' . $oldNc->name);

    $this->actingAs($admin)->get(route('admin.leads.no-whatsapp.index'))
        ->assertOk()->assertSee('Closed NoWA')->assertSee($newNc->name);

    $this->actingAs($admin)->post(route('admin.leads.no-whatsapp.assign'), ['lead_ids' => [$lead->id], 'counselor_id' => $newNc->id])
        ->assertSessionHas('status');

    $lead->refresh();
    expect($lead->status)->toBe('no_whatsapp')
        ->and((int) $lead->assigned_to)->toBe($newNc->id)
        ->and($lead->next_follow_up_at)->not->toBeNull()
        ->and(MatchmakingTimelineEvent::where('lead_id', $lead->id)->where('event_type', 'lead_reopened')->exists())->toBeTrue();
    Notification::assertSentTo($newNc, LeadsBatchAssigned::class);
});

test('an open No WhatsApp lead moves to the new counselor; a lead outside the queue does not', function () {
    $admin = nwUser('admin');
    $newNc = nwUser('matchmaker');
    $open = nwLead('Open NoWA', 'no_whatsapp', nwUser('matchmaker'));
    $outside = nwLead('Plain lead', 'reached', nwUser('matchmaker'));

    $this->actingAs($admin)->post(route('admin.leads.no-whatsapp.assign'), ['lead_ids' => [$open->id, $outside->id], 'counselor_id' => $newNc->id])
        ->assertSessionHas('status');

    expect((int) $open->fresh()->assigned_to)->toBe($newNc->id)
        ->and((int) $outside->fresh()->assigned_to)->not->toBe($newNc->id);
});

test('nothing ticked or no counselor picked shows an error; a plain counselor cannot open the queue', function () {
    $admin = nwUser('admin');
    $this->actingAs($admin)->post(route('admin.leads.no-whatsapp.assign'), [])
        ->assertSessionHasErrors(['lead_ids', 'counselor_id']);

    $this->actingAs(nwUser('matchmaker'))->get(route('admin.leads.no-whatsapp.index'))->assertForbidden();
});

test('a close the admin approves counts as closed by the counselor who asked', function () {
    $nc = nwUser('matchmaker');
    $admin = nwUser('admin');
    $lead = nwLead('Asked to close', 'no_whatsapp', $nc);
    $request = LeadCloseRequest::create(['lead_id' => $lead->id, 'requested_by' => $nc->id, 'from_status' => 'no_whatsapp', 'to_status' => 'closed', 'reason' => 'No WhatsApp and no answer', 'state' => 'pending']);

    $this->actingAs($admin)->post(route('admin.leads.close-requests.approve', $request))->assertSessionHas('status');

    $lead->refresh();
    expect($lead->status)->toBe('closed')->and((int) $lead->closed_by)->toBe($nc->id)
        ->and((int) $lead->previous_assigned_to)->toBe($nc->id)
        ->and(\App\Support\NoWhatsappQueue::query('closed')->pluck('id')->all())->toContain($lead->id);
});

test('the migration fills closed_by and previous_assigned_to for old leads', function () {
    $nc = nwUser('matchmaker');
    $admin = nwUser('admin');
    $this->actingAs($admin);
    $lead = nwLead('Old one', 'no_whatsapp', $nc);
    $request = LeadCloseRequest::create(['lead_id' => $lead->id, 'requested_by' => $nc->id, 'from_status' => 'no_whatsapp', 'to_status' => 'closed', 'reason' => 'No WhatsApp at all here', 'state' => 'pending']);
    \App\Support\LeadGuard::approve($request);
    \Illuminate\Support\Facades\DB::table('leads')->where('id', $lead->id)->update(['closed_by' => null, 'previous_assigned_to' => null]);

    (require database_path('migrations/2026_12_31_090000_add_closed_by_and_previous_assigned_to_to_leads.php'))->up();

    $row = \Illuminate\Support\Facades\DB::table('leads')->find($lead->id);
    expect((int) $row->closed_by)->toBe($nc->id)->and((int) $row->previous_assigned_to)->toBe($nc->id);
});
