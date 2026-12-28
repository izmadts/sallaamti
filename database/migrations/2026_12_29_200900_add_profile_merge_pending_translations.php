<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for merging two pending Nikah profiles (the one whose
// fee is further along is kept).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Profile #:id has a verification payment (:status, Rs :amount, TID :tid). The kept profile #:keep has its own: check whether to refund it.' => 'پروفائل #:id پر تصدیقی ادائیگی موجود ہے (:status، Rs :amount، TID :tid)۔ رکھی گئی پروفائل #:keep کی اپنی ادائیگی ہے: دیکھیں کہ رقم واپس کرنی ہے یا نہیں۔',
            'Two Nikah profiles: the verified one stays as it is (if neither is verified, the one whose fee is further along, else the Keep lead\'s). Only its empty fields are filled from the other, new text (about, expectations, other preferences) is added under its own, and the other\'s photos, interests, shortlists and proposals move to it. The other profile is switched off as "Duplicate of #X". Two verified profiles are never merged.' => 'دو نکاح پروفائلز: تصدیق شدہ پروفائل ویسی ہی رہتی ہے (کوئی تصدیق شدہ نہ ہو تو وہ جس کی فیس آگے ہو، ورنہ رکھی جانے والی لیڈ کی)۔ صرف اس کے خالی خانے دوسری سے بھرے جاتے ہیں، نئی تحریر (تعارف، توقعات، دیگر پسند) اس کی اپنی تحریر کے نیچے لگ جاتی ہے، اور دوسری کی تصاویر، دلچسپیاں، شارٹ لسٹ اور تجاویز اس میں آ جاتی ہیں۔ دوسری پروفائل "#X کی ڈپلیکیٹ" کے طور پر بند ہو جاتی ہے۔ دو تصدیق شدہ پروفائلز کبھی نہیں ملائی جاتیں۔',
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
