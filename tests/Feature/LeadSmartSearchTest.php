<?php

use App\Models\Lead;
use App\Models\User;
use App\Support\LeadSearch;
use Database\Seeders\RoleSeeder;

// NC smart search (owner, 29 Dec 2026): any way of typing a number finds the
// lead, on Admin > Leads, the NC web panel and the NC app.

beforeEach(fn () => $this->seed(RoleSeeder::class));

function searchUser(string $role): User
{
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $u->assignRole($role);

    return $u;
}

test('every way of typing the number finds the same lead', function () {
    $nc = searchUser('matchmaker');
    $lead = Lead::create(['name' => 'Ayesha Bibi', 'phone' => '+923001234567', 'email' => 'ayesha@example.test', 'city' => 'Multan', 'source' => 'manual', 'status' => 'new', 'assigned_to' => $nc->id]);
    $other = Lead::create(['name' => 'Other', 'phone' => '03459876543', 'source' => 'manual', 'status' => 'new', 'assigned_to' => $nc->id]);
    expect($lead->phone_key)->toBe('3001234567');

    foreach (['03001234567', '0300-1234567', '0300 1234567', '+92 300 1234567', '923001234567', '3001234567', '4567', '0300123'] as $typed) {
        $ids = LeadSearch::apply(Lead::query(), $typed)->pluck('id')->all();
        expect($ids)->toBe([$lead->id], "typed: {$typed}");
    }
    expect(LeadSearch::apply(Lead::query(), 'ayesha')->pluck('id')->all())->toBe([$lead->id])
        ->and(LeadSearch::apply(Lead::query(), 'multan')->pluck('id')->all())->toBe([$lead->id])
        ->and(LeadSearch::apply(Lead::query(), '#' . $other->id)->pluck('id')->all())->toBe([$other->id])
        ->and(LeadSearch::apply(Lead::query(), '')->count())->toBe(2);

    // NC web, NC app and admin use it.
    $this->actingAs($nc)->get(route('matchmaker.clients.index', ['search' => '0300-1234567']))
        ->assertOk()->assertSee('Ayesha Bibi')->assertDontSee(route('matchmaker.clients.show', $other), false);
    $this->actingAs($nc, 'sanctum')->getJson('/api/v1/matchmaker/clients?search=' . urlencode('+92 300 1234567'))
        ->assertOk()->assertJsonCount(1, 'clients')->assertJsonPath('clients.0.id', $lead->id);
    $this->actingAs(searchUser('admin'))->get(route('admin.leads.index', ['search' => '923001234567']))
        ->assertOk()->assertSee('Ayesha Bibi')->assertDontSee(route('admin.leads.show', $other), false);
});

test('a changed or cleared phone updates the key, and the fill command finds stale keys', function () {
    $lead = Lead::create(['name' => 'X', 'phone' => '0300 1112223', 'source' => 'manual', 'status' => 'new']);
    $lead->update(['phone' => '0321-4445556']);
    expect($lead->fresh()->phone_key)->toBe('3214445556');

    \Illuminate\Support\Facades\DB::table('leads')->where('id', $lead->id)->update(['phone_key' => null]);
    $this->artisan('leads:phone-keys --dry-run')->expectsOutput('Would update 1 lead(s).')->assertSuccessful();
    expect($lead->fresh()->phone_key)->toBeNull();
    $this->artisan('leads:phone-keys')->expectsOutput('Updated 1 lead(s).')->assertSuccessful();
    expect($lead->fresh()->phone_key)->toBe('3214445556');
});
