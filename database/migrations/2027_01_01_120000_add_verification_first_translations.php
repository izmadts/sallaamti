<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The Nikah payment page shows only the verification fee (with the
// client's counselor) until the profile is verified: no packages before that.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }

        $rows = [
            'Your counselor will help you complete this verification. This is the only payment for now.' => 'آپ کا کاؤنسلر یہ تصدیق مکمل کرنے میں آپ کی مدد کرے گا۔ ابھی صرف یہی ادائیگی ہے۔',
        ];
        $now = now();
        foreach ($rows as $key => $value) {
            DB::table('translations')->insertOrIgnore([
                'locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        rescue(fn () => \App\Models\Translation::forgetCachedTranslations('ur'), null, false);
    }

    public function down(): void
    {
    }
};
