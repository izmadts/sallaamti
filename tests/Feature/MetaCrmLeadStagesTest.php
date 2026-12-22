<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Owner, 21 Dec 2026 ("CRM wala kaam kro"): a Facebook lead-form lead keeps
// Meta's lead id, and every stage it reaches in the admin is sent to Meta
// once (Conversions API for CRM).
class MetaCrmLeadStagesTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Setting::set('meta_pixel_id', '949596857930525');
        Setting::set('meta_conversions_api_token', 'test-token');
        if ($this->name() !== 'test_a_refused_event_is_not_marked_sent') {
            Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        }
    }

    private function admin(): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'CRM Admin '.self::$seq,
            'email' => 'crm-admin-'.self::$seq.'@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $user->assignRole('admin');

        return $user;
    }

    /** @return list<array<string, mixed>> */
    private function sentStages(): array
    {
        return Http::recorded()
            ->map(fn ($pair) => $pair[0]['data'][0] ?? [])
            ->filter(fn ($e) => ($e['custom_data']['event_source'] ?? null) === 'crm')
            ->values()
            ->all();
    }

    public function test_adding_a_form_lead_sends_the_lead_stage_with_meta_lead_id(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), [
            'name' => 'Form Lead',
            'phone' => '0300-1234567',
            'source' => 'facebook',
            'meta_lead_id' => '1234567890123456',
        ])->assertRedirect();

        $lead = Lead::where('name', 'Form Lead')->firstOrFail();
        $this->assertSame('1234567890123456', $lead->meta_lead_id);

        $stages = $this->sentStages();
        $this->assertCount(1, $stages);
        $this->assertSame('Lead', $stages[0]['event_name']);
        $this->assertSame('system_generated', $stages[0]['action_source']);
        $this->assertSame(1234567890123456, $stages[0]['user_data']['lead_id']);
        $this->assertSame([hash('sha256', '923001234567')], $stages[0]['user_data']['ph']);
        $this->assertSame('Sallaamti Admin', $stages[0]['custom_data']['lead_event_source']);
        $this->assertArrayHasKey('Lead', $lead->fresh()->meta_crm_sent);
    }

    public function test_status_changes_send_each_stage_once(): void
    {
        $admin = $this->admin();
        $lead = Lead::create(['name' => 'Stage Lead', 'source' => 'facebook', 'meta_lead_id' => '555000111222333']);

        $update = fn (string $status) => $this->actingAs($admin)->put(route('admin.leads.update', $lead), [
            'name' => 'Stage Lead', 'source' => 'facebook', 'status' => $status, 'meta_lead_id' => '555000111222333',
            // A Follow-up needs the next call date (owner, 22 Dec 2026).
            'next_follow_up_at' => now()->addDay()->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $update('reached');
        $update('contacted'); // Follow-up: no Meta stage
        $update('reached');   // Contacted again: already sent

        $this->assertSame(['Lead', 'Contacted'], array_column($this->sentStages(), 'event_name'));
    }

    public function test_automatic_profile_status_is_sent_too(): void
    {
        $user = User::create(['name' => 'Member', 'email' => 'crm-member@example.test', 'password' => Hash::make('password')]);
        $user->forceFill(['is_active' => true, 'phone' => '03007654321'])->save();
        $profile = NikahProfile::create([
            'user_id' => $user->id, 'age' => 27, 'city' => 'Multan',
            'guardian_name' => 'Guardian', 'guardian_contact' => '03001234567',
        ]);
        $profile->forceFill(['verification_status' => 'pending'])->save();

        $lead = Lead::create(['name' => 'Auto Lead', 'source' => 'facebook', 'phone' => '0300 7654321', 'meta_lead_id' => '777000111222333']);

        $this->assertSame('pending_payment', $lead->fresh()->status);
        $this->assertSame(['Lead', 'Profile Created'], array_column($this->sentStages(), 'event_name'));
    }

    public function test_leads_without_a_meta_id_send_nothing(): void
    {
        $lead = Lead::create(['name' => 'WhatsApp Lead', 'source' => 'whatsapp']);
        $lead->update(['status' => 'reached']);

        $this->assertSame([], $this->sentStages());
    }

    public function test_a_refused_event_is_not_marked_sent(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'bad']], 400)]);

        $lead = Lead::create(['name' => 'Refused', 'source' => 'facebook', 'meta_lead_id' => '999000111222333']);

        $this->assertSame('new', $lead->fresh()->status);
        $this->assertEmpty($lead->fresh()->meta_crm_sent);
    }

    public function test_bad_meta_lead_id_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), [
            'name' => 'Bad Id', 'source' => 'facebook', 'meta_lead_id' => 'abc123',
        ])->assertSessionHasErrors('meta_lead_id');
    }
}
