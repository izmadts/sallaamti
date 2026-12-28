<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\User;
use App\Support\LeadDuplicates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 29 Dec 2026: one lead per person (phone / email unique), a link to
// the existing lead when it is added again, and a merge for old duplicates.
class LeadDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function user(string $role, string $name = 'User'): User
    {
        self::$seq++;
        $u = User::create(['name' => $name, 'email' => "dup{$this::$seq}@example.test", 'password' => Hash::make('Test-Pass-123')]);
        $u->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $u->assignRole($role);

        return $u;
    }

    private function lead(array $attrs): Lead
    {
        return Lead::create($attrs + ['name' => 'Client', 'source' => 'manual', 'status' => 'new']);
    }

    public function test_admin_cannot_add_the_same_number_or_email_twice(): void
    {
        $admin = $this->user('admin', 'Admin');
        $nc = $this->user('matchmaker', 'Ayesha NC');
        $old = $this->lead(['name' => 'Younas', 'phone' => '0300-6651217', 'email' => 'Younas@Example.test', 'assigned_to' => $nc->id]);

        $this->actingAs($admin)->post(route('admin.leads.store'), ['name' => 'Again', 'phone' => '+92 300 6651217', 'source' => 'phone'])
            ->assertSessionHasErrors('phone')->assertSessionHas('duplicate_lead');
        $this->assertSame(route('admin.leads.show', $old), session('duplicate_lead')['url']);
        $this->assertStringContainsString('#' . $old->id, session('errors')->first('phone'));

        $this->actingAs($admin)->post(route('admin.leads.store'), ['name' => 'Again', 'email' => 'younas@example.TEST', 'source' => 'phone'])
            ->assertSessionHasErrors('email');
        $this->assertSame(1, Lead::count());

        // The create form shows the box with the link.
        $this->actingAs($admin)->withSession(['duplicate_lead' => LeadDuplicates::reference($old, $admin)])
            ->get(route('admin.leads.create'))->assertOk()->assertSee('Open this lead')->assertSee(route('admin.leads.show', $old), false);

        // Editing another lead to this number is refused too.
        $other = $this->lead(['name' => 'Other', 'phone' => '03451234567']);
        $this->actingAs($admin)->put(route('admin.leads.update', $other), ['name' => 'Other', 'phone' => '03006651217', 'source' => 'phone', 'status' => 'new'])
            ->assertSessionHasErrors('phone');
        $this->assertSame('03451234567', $other->fresh()->phone);
    }

    public function test_counselor_gets_a_link_only_to_their_own_lead(): void
    {
        $nc = $this->user('matchmaker', 'NC One');
        $nc2 = $this->user('matchmaker', 'NC Two');
        $mine = $this->lead(['name' => 'Mine', 'phone' => '03111111111', 'assigned_to' => $nc->id]);
        $this->lead(['name' => 'Theirs', 'phone' => '03222222222', 'email' => 'theirs@example.test', 'assigned_to' => $nc2->id]);

        $this->actingAs($nc)->post(route('matchmaker.clients.store'), ['name' => 'X', 'phone' => '0311 1111111', 'source' => 'phone'])
            ->assertSessionHasErrors('phone');
        $this->assertSame(route('matchmaker.clients.show', $mine), session('duplicate_lead')['url']);

        $this->actingAs($nc)->post(route('matchmaker.clients.store'), ['name' => 'X', 'email' => 'THEIRS@example.test', 'source' => 'phone'])
            ->assertSessionHasErrors('email');
        $this->assertNull(session('duplicate_lead')['url']);
        $this->assertSame(2, Lead::count());

        // The app: 422 naming the lead, with its id.
        $this->actingAs($nc, 'sanctum')->postJson('/api/v1/matchmaker/clients', ['name' => 'X', 'email' => 'theirs@example.test', 'source' => 'phone'])
            ->assertStatus(422)->assertJsonValidationErrors(['email', 'duplicate_lead_id']);
        $this->assertSame(2, Lead::count());
    }

    public function test_duplicates_page_and_merge(): void
    {
        $admin = $this->user('admin', 'Admin');
        $nc = $this->user('matchmaker', 'NC');
        $a = $this->lead(['name' => 'First', 'phone' => '03451234567', 'assigned_to' => $nc->id, 'notes' => 'called once']);
        $b = $this->lead(['name' => 'Second', 'phone' => '+92 345 1234567', 'email' => 'second@example.test', 'status' => 'contacted']);
        $c = $this->lead(['name' => 'Third', 'email' => 'SECOND@example.test']);
        $this->lead(['name' => 'Alone', 'phone' => '03009999999']);
        MatchmakingTimelineEvent::create(['lead_id' => $b->id, 'event_type' => 'note', 'description' => 'from b']);

        $groups = LeadDuplicates::groups();
        $this->assertCount(1, $groups);
        $this->assertSame([$a->id, $b->id, $c->id], $groups[0]->pluck('id')->all());
        // Furthest along: Follow-up beats New.
        $this->assertSame($b->id, LeadDuplicates::suggestedKeeper($groups[0])->id);

        $this->actingAs($admin)->get(route('admin.leads.duplicates.index'))->assertOk()->assertSee('First')->assertSee('Third')->assertDontSee('Alone');
        $this->actingAs($nc)->get(route('admin.leads.duplicates.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.leads.duplicates.merge'), ['keep_id' => $b->id, 'lead_ids' => [$a->id, $b->id, $c->id]])
            ->assertSessionHas('status');

        $b->refresh();
        $this->assertSame('contacted', $b->status);
        $this->assertStringContainsString('called once', $b->notes);
        $this->assertSame(1, MatchmakingTimelineEvent::where('lead_id', $b->id)->where('description', 'from b')->count());
        foreach ([$a, $c] as $gone) {
            $gone->refresh();
            $this->assertSame('closed', $gone->status);
            $this->assertNull($gone->phone);
            $this->assertNull($gone->email);
            $this->assertStringStartsWith('Duplicate of lead #' . $b->id, $gone->notes);
        }
        $this->assertCount(0, LeadDuplicates::groups());
        $this->assertSame(2, MatchmakingTimelineEvent::where('lead_id', $b->id)->where('event_type', 'lead_merged')->count());
    }
}
