<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for the "New Nikah Profile" button (client first, then
// the profile wizard). Rows that already exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'New Nikah Profile' => 'نیا نکاح پروفائل',
            'Client details' => 'کلائنٹ کی تفصیل',
            'Nikah profile wizard' => 'نکاح پروفائل وزرڈ',
            'Fill in who the client is. Next the profile wizard opens with these details filled in, and the finished profile is linked to this client.' => 'کلائنٹ کی تفصیل بھریں۔ اس کے بعد پروفائل وزرڈ کھلے گا، یہ تفصیل پہلے سے بھری ہوگی، اور مکمل پروفائل اسی کلائنٹ سے جڑ جائے گی۔',
            'Next: profile wizard' => 'آگے: پروفائل وزرڈ',
            'This client is already on your list and has a profile.' => 'یہ کلائنٹ پہلے سے آپ کی لسٹ میں ہے اور اس کی پروفائل بنی ہوئی ہے۔',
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
