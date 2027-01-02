<?php

use App\Models\User;
use App\Rules\MinWords;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// Owner, 2 Jan 2027: family counseling needs the problem in at least 100 words.

function cmwMember(): User
{
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);

    return $u;
}

it('counts Urdu and English words', function () {
    expect(MinWords::count('ہمارے گھر میں، بہت مسئلہ ہے۔ please help'))->toBe(8)
        ->and(MinWords::count("  one\ntwo   three "))->toBe(3)
        ->and(MinWords::count(''))->toBe(0);
});

it('refuses a short problem on the website and takes a detailed one', function () {
    $user = cmwMember();

    $this->actingAs($user)->post(route('counseling.book.step.save', 'describe'), ['subject' => 'Help', 'description' => 'ghar mein masla hai'])
        ->assertSessionHasErrors('description');

    $this->actingAs($user)->post(route('counseling.book.step.save', 'describe'), ['subject' => 'Help', 'description' => str_repeat('masla ', 100)])
        ->assertSessionDoesntHaveErrors('description');

    // Urgent: 30 words are enough.
    $this->actingAs($user)->post(route('counseling.book.step.save', 'describe'), ['subject' => 'Help', 'description' => str_repeat('khatra ', 30), 'is_urgent' => 1])
        ->assertSessionDoesntHaveErrors('description');
});

it('refuses a short problem in the app', function () {
    $user = cmwMember();

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/counseling/bookings', ['subject' => 'Help', 'description' => 'ghar mein masla hai', 'category' => 'marital'])
        ->assertStatus(422)->assertJsonValidationErrors('description');
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/counseling/bookings', ['subject' => 'Help', 'description' => str_repeat('masla ', 100), 'category' => 'marital'])
        ->assertJsonMissingValidationErrors('description');
});
