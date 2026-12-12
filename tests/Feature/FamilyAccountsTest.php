<?php

use App\Models\NikahProfile;
use App\Models\User;
use App\Services\FamilyAccounts;
use Spatie\Permission\Models\Role;

// "Make a profile for my son/daughter" (owner, 12 Dec 2026): a parent makes a
// separate account per child and switches into it (app: token, web: session).

beforeEach(function () {
    Role::findOrCreate('member');
});

function familyParent(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'is_active' => true, 'email_verified_at' => now(), 'gender' => 'male', 'phone' => '03001112233', 'name' => 'Irfan Ali',
    ], $attrs));
}

test('the app adds a son, lists him and switches into his account', function () {
    $parent = familyParent();

    $this->actingAs($parent, 'sanctum')->postJson('/api/v1/family/children', ['name' => 'Ali Irfan', 'gender' => 'male'])
        ->assertCreated()
        ->assertJsonPath('child.name', 'Ali Irfan')
        ->assertJsonPath('child.has_nikah_profile', false);

    $child = User::where('name', 'Ali Irfan')->firstOrFail();
    expect($child->guardian_user_id)->toBe($parent->id)
        ->and($child->email)->toBeNull()
        ->and($child->phone)->toBeNull()
        ->and($child->hasRole('member'))->toBeTrue();

    $this->actingAs($parent, 'sanctum')->getJson('/api/v1/family/children')
        ->assertOk()->assertJsonPath('can_add', true)->assertJsonCount(1, 'children');

    $res = $this->actingAs($parent, 'sanctum')->postJson("/api/v1/family/children/{$child->id}/switch")
        ->assertOk()
        ->assertJsonPath('user.id', $child->id)
        ->assertJsonPath('user.guardian.name', 'Irfan Ali');
    expect($res->json('token'))->toBeString();
});

test('nobody else can switch into a child account', function () {
    $parent = familyParent();
    $child = app(FamilyAccounts::class)->createChild($parent, ['name' => 'Sara', 'gender' => 'female']);
    $stranger = familyParent(['phone' => '03009998877', 'email' => 'other@example.com']);

    $this->actingAs($stranger, 'sanctum')->postJson("/api/v1/family/children/{$child->id}/switch")->assertForbidden();
});

test('a child account cannot add children of its own', function () {
    $parent = familyParent();
    $child = app(FamilyAccounts::class)->createChild($parent, ['name' => 'Sara', 'gender' => 'female']);

    $this->actingAs($child, 'sanctum')->postJson('/api/v1/family/children', ['name' => 'X', 'gender' => 'male'])
        ->assertStatus(422);
    $this->actingAs($child, 'sanctum')->getJson('/api/v1/family/children')->assertJsonPath('can_add', false);
});

test('the child email or phone must not already be used', function () {
    $parent = familyParent();

    $this->actingAs($parent, 'sanctum')->postJson('/api/v1/family/children', ['name' => 'Ali', 'gender' => 'male', 'phone' => '03001112233'])
        ->assertStatus(422)->assertJsonValidationErrors('phone');
});

test("a child's nikah profile starts with the parent as guardian", function () {
    $parent = familyParent();
    $child = app(FamilyAccounts::class)->createChild($parent, ['name' => 'Sara', 'gender' => 'female']);

    $profile = NikahProfile::create(['user_id' => $child->id, 'city' => 'Lahore', 'date_of_birth' => now()->subYears(24)->toDateString()]);

    expect($profile->guardian_name)->toBe('Irfan Ali')
        ->and($profile->guardian_contact)->toBe('03001112233')
        ->and($profile->guardian_relation)->toBe('Father');
});

test('the website switches into a child account and back', function () {
    $parent = familyParent();

    $this->actingAs($parent)->post(route('family.children.store'), ['name' => 'Sara Irfan', 'gender' => 'female'])
        ->assertRedirect(route('family.index'));
    $child = User::where('name', 'Sara Irfan')->firstOrFail();

    $this->actingAs($parent)->get(route('family.index'))->assertOk()->assertSee('Sara Irfan');

    $this->post(route('family.children.switch', $child))->assertRedirect(route('nikah.create'));
    $this->assertAuthenticatedAs($child);

    $this->get(route('family.index'))->assertRedirect(route('nikah.create'));

    $this->post(route('family.switch-back'))->assertRedirect(route('family.index'));
    $this->assertAuthenticatedAs($parent);
});

test('switch back is refused without a switch in this session', function () {
    $parent = familyParent();
    $child = app(FamilyAccounts::class)->createChild($parent, ['name' => 'Sara', 'gender' => 'female']);

    $this->actingAs($child)->post(route('family.switch-back'))->assertForbidden();
});
