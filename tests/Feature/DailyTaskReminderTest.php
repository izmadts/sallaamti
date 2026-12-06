<?php

use App\Models\User;
use App\Notifications\DailyTasksReminder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

// Owner, 6 Dec 2026: remind members of today's tasks at the time they did
// them last time, once a day, only while today's tasks are not finished.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Notification::fake();
    Cache::flush();
});
afterEach(fn () => Carbon::setTestNow());

test('the reminder comes at yesterday\'s time, once, and not when today is done', function () {
    $u = User::factory()->create(['is_active' => true]);
    // Yesterday the first task was at 19:10 (Pakistan time).
    DB::table('member_daily_tasks')->insert([
        'user_id' => $u->id, 'day' => '2026-12-06', 'task' => 'read',
        'created_at' => Carbon::parse('2026-12-06 19:10', 'Asia/Karachi')->utc(),
    ]);

    Carbon::setTestNow(Carbon::parse('2026-12-07 18:00', 'Asia/Karachi'));
    $this->artisan('journey:remind-daily-tasks')->assertSuccessful();
    Notification::assertNothingSent();

    Carbon::setTestNow(Carbon::parse('2026-12-07 19:15', 'Asia/Karachi'));
    $this->artisan('journey:remind-daily-tasks')->assertSuccessful();
    Notification::assertSentToTimes($u, DailyTasksReminder::class, 1);

    // Same window again: not twice.
    $this->artisan('journey:remind-daily-tasks')->assertSuccessful();
    Notification::assertSentToTimes($u, DailyTasksReminder::class, 1);
});

test('no reminder when today\'s tasks are all done', function () {
    $u = User::factory()->create(['is_active' => true]);
    DB::table('member_daily_tasks')->insert(['user_id' => $u->id, 'day' => '2026-12-06', 'task' => 'read', 'created_at' => Carbon::parse('2026-12-06 09:00', 'Asia/Karachi')->utc()]);
    foreach (['read', 'learn', 'comment', 'ameen'] as $t) {
        DB::table('member_daily_tasks')->insert(['user_id' => $u->id, 'day' => '2026-12-07', 'task' => $t, 'created_at' => now()]);
    }
    Carbon::setTestNow(Carbon::parse('2026-12-07 09:05', 'Asia/Karachi'));
    $this->artisan('journey:remind-daily-tasks')->assertSuccessful();
    Notification::assertNothingSent();
});
