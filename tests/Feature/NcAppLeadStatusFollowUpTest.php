<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// Owner, 24 Dec 2026: in the NC app a counselor must be able to change a
// lead's status, set the next call, and see follow-ups listed by urgency,
// the same way the admin and web panels manage leads.
class NcAppLeadStatusFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        Notification::fake();
    }

    private function counselor(): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'NC ' . self::$seq,
            'email' => 'nc-status-' . self::$seq . '@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $user->assignRole('matchmaker');

        return $user;
    }

    private function lead(User $nc, array $extra = []): Lead
    {
        return Lead::create(array_merge([
            'name' => 'Lead ' . (++self::$seq),
            'phone' => '03001112233',
            'source' => 'manual',
            'status' => 'new',
            'assigned_to' => $nc->id,
            'created_by' => $nc->id,
        ], $extra));
    }

    public function test_saving_a_verified_lead_with_its_own_status_works(): void
    {
        $nc = $this->counselor();
        $lead = $this->lead($nc, ['status' => 'verified']);

        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$lead->id}", ['notes' => 'Called, all good', 'status' => 'verified'])
            ->assertOk()->assertJsonPath('client.status', 'verified');

        // A counselor still cannot mark a lead verified by hand.
        $other = $this->lead($nc);
        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$other->id}", ['status' => 'verified'])->assertStatus(422);
        $this->actingAs($nc)->patchJson("/api/v1/matchmaker/clients/{$other->id}", ['status' => 'reached'])->assertOk()->assertJsonPath('client.status', 'reached');
    }

    public function test_quick_update_sets_status_and_next_call(): void
    {
        $nc = $this->counselor();
        $lead = $this->lead($nc, ['next_follow_up_at' => now()->subDays(3)]);

        // Open status needs a future date.
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'contacted'])
            ->assertStatus(422)->assertJsonValidationErrors('next_follow_up_at');

        $date = now()->addDays(2)->toDateString();
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'contacted', 'next_follow_up_at' => $date, 'call_note' => 'Will call back'])
            ->assertOk()
            ->assertJsonPath('client.status', 'contacted')
            ->assertJsonPath('client.next_follow_up_at', $date)
            ->assertJsonPath('client.follow_up_urgency', 'upcoming');

        $this->assertDatabaseHas('matchmaking_timeline_events', ['lead_id' => $lead->id, 'event_type' => 'status_changed']);

        // Verified is not a counselor's choice.
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'verified'])->assertStatus(422);

        // Since 25 Dec 2026 a counselor's close is a request for the admin
        // (LeadCloseRequestTest); closing by the admin clears the date.
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'not_interested', 'close_reason' => 'Family said no, not interested'])
            ->assertOk()->assertJsonPath('close_requested', true)->assertJsonPath('client.status', 'contacted');
        $lead->update(['status' => 'not_interested']);
        $this->assertNull($lead->fresh()->next_follow_up_at);

        // Since 27 Dec 2026 a closed lead is no longer the counselor's.
        $this->assertNull($lead->fresh()->assigned_to);
        $this->actingAs($nc)->postJson("/api/v1/matchmaker/clients/{$lead->id}/quick-update", ['status' => 'contacted'])->assertForbidden();
    }

    public function test_list_has_due_filter_and_urgent_calls_first(): void
    {
        $nc = $this->counselor();
        $upcoming = $this->lead($nc, ['status' => 'contacted', 'next_follow_up_at' => now()->addDays(3)]);
        $overdue = $this->lead($nc, ['status' => 'contacted', 'next_follow_up_at' => now()->subDays(6)]);
        $today = $this->lead($nc, ['status' => 'contacted', 'next_follow_up_at' => now()]);
        $closed = $this->lead($nc, ['status' => 'closed', 'next_follow_up_at' => now()->subDays(9)]);

        $response = $this->actingAs($nc)->getJson('/api/v1/matchmaker/clients')->assertOk();
        $this->assertSame([$overdue->id, $today->id, $upcoming->id, $closed->id], collect($response->json('clients'))->pluck('id')->all());
        $this->assertSame('overdue', $response->json('clients.0.follow_up_urgency'));
        $this->assertSame(6, $response->json('clients.0.days_late'));

        $due = collect($this->actingAs($nc)->getJson('/api/v1/matchmaker/clients?due=1')->json('clients'))->pluck('id')->all();
        $this->assertSame([$overdue->id, $today->id], $due);
    }
}
