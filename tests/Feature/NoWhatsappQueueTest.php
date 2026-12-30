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

    $all = \App\Support\NoWhatsappQueue::query('all')->pluck('id');
    expect($all)->toContain($now->id, $wasNoWa->id, $reasoned->id, $old->id)->not->toContain($other->id)
        ->and(\App\Support\NoWhatsappQueue::query('closed')->pluck('id'))->not->toContain($now->id)
        ->and(\App\Support\NoWhatsappQueue::query('open')->pluck('id')->all())->toBe([$now->id])
        ->and(\App\Support\NoWhatsappQueue::waitingCount())->toBe(3);
});

test('admin sees the queue page and gives closed No WhatsApp leads to a new counselor', function () {
    $admin = nwUser('admin');
    $oldNc = nwUser('matchmaker');
    $newNc = nwUser('matchmaker');
    $lead = nwLead('Closed NoWA', 'no_whatsapp', $oldNc);
    $lead->update(['status' => 'closed']);
    expect($lead->fresh()->assigned_to)->toBeNull();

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
