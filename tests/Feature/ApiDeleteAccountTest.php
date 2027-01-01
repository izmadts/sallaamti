<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('deletes (deactivates) an account after the right password and logs out every device', function () {
    $user = User::factory()->create([
        'phone' => '03009990101', 'is_active' => true,
        'password' => Hash::make('secret-pass-1'),
        'has_real_password' => true,
    ]);
    $user->createToken('phone');
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/profile/delete-account', ['password' => 'wrong'])
        ->assertStatus(422)->assertJsonValidationErrors('password');
    expect($user->fresh()->deactivated_at)->toBeNull();

    $this->postJson('/api/v1/profile/delete-account', ['password' => 'secret-pass-1'])
        ->assertOk()->assertJsonStructure(['message']);

    expect($user->fresh()->deactivated_at)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(0);
});

it('asks a Google-only account to type DELETE instead of a password', function () {
    $user = User::factory()->create(['phone' => '03009990102', 'is_active' => true, 'has_real_password' => false]);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/profile/delete-account', ['confirm' => 'yes'])
        ->assertStatus(422)->assertJsonValidationErrors('confirm');

    $this->postJson('/api/v1/profile/delete-account', ['confirm' => 'DELETE'])->assertOk();

    expect($user->fresh()->deactivated_at)->not->toBeNull();
});
