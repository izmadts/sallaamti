<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for the client stage tag on every lead and its profile
// buttons. Rows that already exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'No account yet' => 'ابھی اکاؤنٹ نہیں',
            'Account made, no profile yet' => 'اکاؤنٹ بن گیا، پروفائل ابھی نہیں',
            'Making the profile' => 'پروفائل بن رہی ہے',
            'Profile made, fee pending' => 'پروفائل بن گئی، فیس باقی',
            'Fee sent, admin checking' => 'فیس بھیج دی، ایڈمن چیک کر رہا ہے',
            'Rejected' => 'مسترد',
            'Make profile' => 'پروفائل بنائیں',
            'Complete profile' => 'پروفائل مکمل کریں',
            'Profile' => 'پروفائل',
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
