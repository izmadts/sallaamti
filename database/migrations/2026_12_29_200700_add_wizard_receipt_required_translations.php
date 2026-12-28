<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for the wizard payment step: the receipt photo is
// required with a method or TID.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Attach the receipt photo, or choose "Not paid yet" to skip the fee for now.' => 'رسید کی تصویر لگائیں، یا ابھی فیس چھوڑنے کے لیے "ابھی ادا نہیں کیا" چنیں۔',
            'Choose how the fee was paid (JazzCash or bank).' => 'بتائیں فیس کیسے ادا ہوئی (جاز کیش یا بینک)۔',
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
