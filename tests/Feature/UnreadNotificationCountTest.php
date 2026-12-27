<?php

use App\Models\User;
use App\Support\UnreadNotifications;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class UnreadCountTestNotice extends Notification
{
    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return ['type' => 'test', 'message' => 'Hello'];
    }
}

function unreadCountUser(): User
{
    return User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
}

it('answers the unread count from a one-minute cache', function () {
    $user = unreadCountUser();
    $user->notify(new UnreadCountTestNotice);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJson(['unread_count' => 1]);
    expect(Cache::get(UnreadNotifications::key($user->id)))->toBe(1);

    // A row written behind the app's back (no event) waits for the cache.
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'x', 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
        'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 1]);
});

it('shows a new notification straight away', function () {
    $user = unreadCountUser();
    Sanctum::actingAs($user);
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 0]);

    $user->notify(new UnreadCountTestNotice);
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 1]);
});

it('clears the count when notifications are read', function () {
    $user = unreadCountUser();
    $user->notify(new UnreadCountTestNotice);
    $user->notify(new UnreadCountTestNotice);
    Sanctum::actingAs($user);
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 2]);

    $id = $user->notifications()->first()->id;
    $this->postJson('/api/v1/notifications/'.$id.'/read')->assertOk();
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 1]);

    $this->postJson('/api/v1/notifications/read-all')->assertOk();
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 0]);
});

it('keeps each member to their own count', function () {
    $a = unreadCountUser();
    $b = unreadCountUser();
    $a->notify(new UnreadCountTestNotice);

    Sanctum::actingAs($b);
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 0]);
    Sanctum::actingAs($a);
    $this->getJson('/api/v1/notifications/unread-count')->assertJson(['unread_count' => 1]);
});
