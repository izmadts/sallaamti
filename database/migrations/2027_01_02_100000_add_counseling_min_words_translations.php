<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Family counseling: the problem explained in at least 100 words (30 when
// urgent), with a word counter.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }

        $rows = [
            'Please explain your problem in detail: at least :min words (you wrote :count).' => 'براہ کرم اپنا مسئلہ تفصیل سے بتائیں: کم از کم :min الفاظ (آپ نے :count الفاظ لکھے)۔',
            'Explain your problem in detail' => 'اپنا مسئلہ تفصیل سے بتائیں',
            'What is happening, since when, who is involved and what you have tried. At least :min words, in Urdu or English.' => 'کیا ہو رہا ہے، کب سے، کون شامل ہے اور آپ نے اب تک کیا کوشش کی۔ کم از کم :min الفاظ، اردو یا انگریزی میں۔',
            'words' => 'الفاظ',
            'Write a little more' => 'تھوڑا اور لکھیں',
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
