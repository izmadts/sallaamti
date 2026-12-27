<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 27 Dec 2026: Urdu for the counselor's DP upload (NC app "Help & more").
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Your picture has been updated.' => 'آپ کی تصویر اپ ڈیٹ ہو گئی ہے۔',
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
