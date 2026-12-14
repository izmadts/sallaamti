<?php

use App\Models\DuaRequest;
use App\Models\User;

// 14 Dec 2026: on a weak connection the app timed out and the member tried
// again; a retry with the same client_ref must not post twice.

test('a retried wall post with the same client_ref is stored once', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $payload = ['body' => 'اللهم صل على محمد', 'kind' => 'general', 'client_ref' => 'abc-123'];

    $this->actingAs($u, 'sanctum')->postJson('/api/v1/wall/dua', $payload)->assertCreated();
    $this->actingAs($u, 'sanctum')->postJson('/api/v1/wall/dua', $payload)->assertCreated()->assertJsonStructure(['message', 'status']);

    expect(DuaRequest::where('user_id', $u->id)->count())->toBe(1);
});

test('a different client_ref is a new post', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);

    $this->actingAs($u, 'sanctum')->postJson('/api/v1/wall/dua', ['body' => 'One', 'client_ref' => 'a'])->assertCreated();
    $this->actingAs($u, 'sanctum')->postJson('/api/v1/wall/dua', ['body' => 'Two', 'client_ref' => 'b'])->assertCreated();

    expect(DuaRequest::where('user_id', $u->id)->count())->toBe(2);
});
