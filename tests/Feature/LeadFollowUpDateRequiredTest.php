<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Owner, 22 Dec 2026: a lead set to "Follow-up" (key 'contacted') must have
// the date of the next call, so it appears in "Calls Due Today".
class LeadFollowUpDateRequiredTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RoleSeeder::class);
        $admin = User::create(['name' => 'Admin', 'email' => 'fu-admin@example.test', 'password' => Hash::make('password')]);
        $admin->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_follow_up_without_a_date_is_refused_with_a_message(): void
    {
        $admin = $this->admin();
        $lead = Lead::create(['name' => 'Call Back', 'source' => 'facebook']);

        $this->actingAs($admin)->from(route('admin.leads.show', $lead))
            ->put(route('admin.leads.update', $lead), ['name' => 'Call Back', 'source' => 'facebook', 'status' => 'contacted'])
            ->assertRedirect(route('admin.leads.show', $lead))
            ->assertSessionHasErrors(['next_follow_up_at' => 'Status is Follow-up: pick the date of the next call.']);

        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_follow_up_with_a_date_saves_and_counts_as_due_on_that_day(): void
    {
        $admin = $this->admin();
        $lead = Lead::create(['name' => 'Call Back', 'source' => 'facebook']);

        $this->actingAs($admin)
            ->put(route('admin.leads.update', $lead), [
                'name' => 'Call Back', 'source' => 'facebook', 'status' => 'contacted',
                'next_follow_up_at' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('contacted', $lead->fresh()->status);
        $this->actingAs($admin)->get(route('admin.leads.index'))
            ->assertOk()
            ->assertSee('Calls Due Today')
            ->assertSee('How to work a lead');
    }

    // Owner, 24 Dec 2026: closing a lead removes its follow-up date, so the
    // "Calls Due Today" count goes down.
    public function test_closing_a_lead_removes_its_follow_up_and_lowers_calls_due(): void
    {
        $admin = $this->admin();
        $lead = Lead::create(['name' => 'Overdue', 'source' => 'facebook', 'status' => 'contacted', 'next_follow_up_at' => now()->subDays(3)]);

        $due = fn () => Lead::whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES)->count();
        $this->assertSame(1, $due());

        $this->actingAs($admin)
            ->put(route('admin.leads.update', $lead), [
                'name' => 'Overdue', 'source' => 'facebook', 'status' => 'closed',
                'next_follow_up_at' => now()->subDays(3)->toDateString(),
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($lead->fresh()->next_follow_up_at);
        $this->assertSame(0, $due());

        // Any other way of closing it too (NC app, profile sync, ...).
        $other = Lead::create(['name' => 'Other', 'source' => 'facebook', 'status' => 'contacted', 'next_follow_up_at' => now()]);
        $other->update(['status' => 'not_interested']);
        $this->assertNull($other->fresh()->next_follow_up_at);
    }

    public function test_other_statuses_still_save_without_a_date(): void
    {
        $admin = $this->admin();
        $lead = Lead::create(['name' => 'Reached', 'source' => 'facebook']);

        $this->actingAs($admin)
            ->put(route('admin.leads.update', $lead), ['name' => 'Reached', 'source' => 'facebook', 'status' => 'reached'])
            ->assertSessionHasNoErrors();

        $this->assertSame('reached', $lead->fresh()->status);
    }
}
