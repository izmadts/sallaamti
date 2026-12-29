<?php

use App\Models\Lead;
use App\Models\User;
use App\Notifications\CounselorLeadsLate;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;

// Owner, 29 Dec 2026: a lead is New for 24 hours; still New after that it
// shows as "Late: no contact" (every project), with its own chip and count.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function lateNc(): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->assignRole('matchmaker');

    return $user;
}

function leadAged(int $hours, ?User $nc = null, string $status = 'new', string $interest = 'nikah'): Lead
{
    $lead = Lead::create(['name' => 'Test Lead ' . $hours . 'h', 'assigned_to' => $nc?->id, 'interest' => $interest]);
    $lead->forceFill(['status' => $status, 'created_at' => now()->subHours($hours)])->saveQuietly();

    return $lead->fresh();
}

test('a New lead is Late after 24 hours, in every project; other statuses never are', function () {
    expect(leadAged(2)->isLate())->toBeFalse()
        ->and(leadAged(30)->isLate())->toBeTrue()
        ->and(leadAged(30, interest: 'quran')->isLate())->toBeTrue()
        ->and(leadAged(30, status: 'reached')->isLate())->toBeFalse()
        ->and(leadAged(30)->displayStatusLabel())->toBe('Late: no contact')
        ->and(leadAged(2)->displayStatusLabel())->toBe('New');
});

test('admin leads: New and Late chips count and filter apart', function () {
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $fresh = leadAged(2);
    $late = leadAged(30);

    $this->actingAs($admin)->get(route('admin.leads.index'))
        ->assertOk()
        ->assertSee('New · 1')
        ->assertSee('Late: no contact · 1');

    $this->actingAs($admin)->get(route('admin.leads.index', ['status' => ['late']]))
        ->assertOk()
        ->assertSee($late->name)
        ->assertDontSee($fresh->name);
});

test('NC website: Late chip filters the counselor\'s own late leads', function () {
    $nc = lateNc();
    $fresh = leadAged(2, $nc);
    $late = leadAged(30, $nc);

    $this->actingAs($nc)->get(route('matchmaker.clients.index', ['status' => ['late']]))
        ->assertOk()
        ->assertSee($late->name)
        ->assertDontSee($fresh->name);
});

test('NC app: new builds get New and Late apart, older builds keep every New lead under New', function () {
    $nc = lateNc();
    leadAged(2, $nc);
    leadAged(30, $nc);

    $new = $this->actingAs($nc, 'sanctum')->withHeader('X-App-Build', '33')->getJson('/api/v1/matchmaker/clients?status=new')->assertOk();
    expect($new->json('total'))->toBe(1)
        ->and($new->json('stats.new'))->toBe(1)
        ->and($new->json('stats.late'))->toBe(1);

    $late = $this->actingAs($nc, 'sanctum')->withHeader('X-App-Build', '33')->getJson('/api/v1/matchmaker/clients?status=late')->assertOk();
    expect($late->json('total'))->toBe(1)->and($late->json('clients.0.is_late'))->toBeTrue();

    $old = $this->actingAs($nc, 'sanctum')->withHeader('X-App-Build', '32')->getJson('/api/v1/matchmaker/clients?status=new')->assertOk();
    expect($old->json('total'))->toBe(2)
        ->and($old->json('stats.new'))->toBe(2)
        ->and($old->json('stats'))->not->toHaveKey('late');
});

test('leads:late-alerts tells the counselor once, when the lead crosses 24 hours', function () {
    Notification::fake();
    $nc = lateNc();
    $other = lateNc();
    $just = leadAged(24, $nc);  // just crossed (5 minutes ago): told
    $just->forceFill(['created_at' => now()->subHours(24)->subMinutes(5)])->saveQuietly();
    leadAged(30, $other);       // crossed hours ago: already told
    leadAged(20, $other);       // not late yet
    leadAged(24, $other, 'reached'); // was called

    $this->artisan('leads:late-alerts')->assertSuccessful();

    Notification::assertSentTo($nc, CounselorLeadsLate::class, fn ($n) => $n->count === 1);
    Notification::assertNotSentTo($other, CounselorLeadsLate::class);
});
