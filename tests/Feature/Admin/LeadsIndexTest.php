<?php

namespace Tests\Feature\Admin;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Regression test for the 21 Nov 2026 /admin/leads 500 (filteredLeadsQuery()
// refactor in 8f815c4 moved $statuses/$sort out of index()'s own scope,
// which the view still read — php -l and a Blade cache rebuild both missed
// this since it only breaks at actual runtime, not compile time; a fast
// hotfix branch caught and fixed it before this test existed). Covers the
// index page (with filters, since that's exactly where the bug was) and the
// show page's Next/Previous nav added the same day.
class LeadsIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function makeAdmin(): User
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        $user->assignRole('admin');

        return $user;
    }

    public function test_leads_index_loads_with_no_filters(): void
    {
        $admin = $this->makeAdmin();
        Lead::create(['name' => 'A', 'status' => 'new', 'source' => 'manual']);
        Lead::create(['name' => 'B', 'status' => 'account_registered', 'source' => 'manual']);
        Lead::create(['name' => 'C', 'status' => 'pending_payment', 'source' => 'manual']);
        Lead::create(['name' => 'D', 'status' => 'verified', 'source' => 'manual']);
        Lead::create(['name' => 'E', 'status' => 'closed', 'source' => 'manual']);

        $this->actingAs($admin)->get('/admin/leads')->assertOk();
    }

    public function test_leads_index_loads_with_status_filter_and_each_sort(): void
    {
        $admin = $this->makeAdmin();
        Lead::create(['name' => 'A', 'status' => 'contacted', 'source' => 'manual']);
        Lead::create(['name' => 'B', 'status' => 'new', 'source' => 'manual']);

        $this->actingAs($admin)->get('/admin/leads?status[]=contacted')->assertOk();
        $this->actingAs($admin)->get('/admin/leads?sort=newest')->assertOk();
        $this->actingAs($admin)->get('/admin/leads?sort=follow_up')->assertOk();
        $this->actingAs($admin)->get('/admin/leads?sort=priority')->assertOk();
        $this->actingAs($admin)->get('/admin/leads?follow_ups_due=1')->assertOk();
    }

    public function test_lead_show_page_loads_with_next_previous_nav(): void
    {
        $admin = $this->makeAdmin();
        $first = Lead::create(['name' => 'A', 'status' => 'new', 'source' => 'manual']);
        Lead::create(['name' => 'B', 'status' => 'new', 'source' => 'manual']);

        $this->actingAs($admin)->get("/admin/leads/{$first->id}")->assertOk();
    }
    // Owner (6 Dec 2026): the cards count only what the filters show, and the
    // "Lead for" cards count each module within the other filters.
    public function test_cards_follow_the_filters(): void
    {
        $admin = $this->makeAdmin();
        Lead::create(['name' => 'N1', 'status' => 'new', 'source' => 'manual', 'interest' => 'nikah', 'city' => 'Lahore']);
        Lead::create(['name' => 'N2', 'status' => 'contacted', 'source' => 'manual', 'interest' => 'nikah', 'city' => 'Multan']);
        Lead::create(['name' => 'Q1', 'status' => 'new', 'source' => 'manual', 'interest' => 'quran', 'city' => 'Lahore']);
        Lead::create(['name' => 'Q2', 'status' => 'new', 'source' => 'manual', 'interest' => 'quran', 'city' => 'Lahore']);

        $r = $this->actingAs($admin)->get('/admin/leads?interest=quran')->assertOk();
        $this->assertSame(2, $r->viewData('stats')['new']);
        $this->assertSame(0, $r->viewData('stats')['contacted']);
        $this->assertSame(['nikah' => 2, 'quran' => 2], array_map('intval', $r->viewData('interestCounts')));

        $r = $this->actingAs($admin)->get('/admin/leads?city=Lahore&status[]=new')->assertOk();
        $this->assertSame(['nikah' => 1, 'quran' => 2], array_map('intval', $r->viewData('interestCounts')));
        $this->assertSame(3, $r->viewData('stats')['new']);
        $r->assertSee('All leads');
    }
}
