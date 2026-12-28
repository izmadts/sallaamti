<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 28 Dec 2026: Urdu for the counselor's "My reopen requests" page. Rows that
// already exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'My reopen requests' => 'میری ری اوپن درخواستیں',
            "Closed clients you asked to reopen, and the admin's answer (last 60 days)." => 'بند کلائنٹس جنہیں دوبارہ کھولنے کی آپ نے درخواست کی، اور ایڈمن کا جواب (پچھلے 60 دن)۔',
            'Approved' => 'منظور',
            'Not approved' => 'منظور نہیں ہوئی',
            'Closed' => 'بند',
            'Waiting for the admin' => 'ایڈمن کے جواب کا انتظار',
            'Asked' => 'درخواست',
            'Answered' => 'جواب',
            'Admin' => 'ایڈمن',
            'Open client' => 'کلائنٹ کھولیں',
            'You have no reopen requests.' => 'آپ کی کوئی ری اوپن درخواست نہیں۔',
        ];
        $have = DB::table('translations')->where('locale', 'ur')->where('group', 'db')
            ->pluck('key')->map(fn ($k) => mb_strtolower($k))->flip();
        $now = now();
        $insert = [];
        foreach ($rows as $key => $value) {
            if (! $have->has(mb_strtolower($key))) {
                $insert[] = ['locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        if ($insert) {
            DB::table('translations')->insertOrIgnore($insert);
        }
        rescue(fn () => \App\Models\Translation::forgetCachedTranslations('ur'), null, false);
    }

    public function down(): void
    {
    }
};
