<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for joining a duplicate's pending Nikah profile into the
// verified one (Admin > Leads > Duplicates).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Both Nikah profiles (#:a and #:b) are verified. These are likely two different people, so they are not merged.' => 'دونوں نکاح پروفائلز (#:a اور #:b) تصدیق شدہ ہیں۔ یہ غالباً دو الگ لوگ ہیں، اس لیے انہیں نہیں ملایا گیا۔',
            'Neither Nikah profile (#:a or #:b) is verified yet. Verify the right one first (or reject the wrong one), then merge.' => 'کوئی نکاح پروفائل (#:a یا #:b) ابھی تصدیق شدہ نہیں۔ پہلے درست پروفائل کی تصدیق کریں (یا غلط کو رد کریں)، پھر ملائیں۔',
            'Nikah profiles #:a and #:b are of different genders, so they are two different people.' => 'نکاح پروفائلز #:a اور #:b کی جنس الگ ہے، اس لیے یہ دو الگ لوگ ہیں۔',
            'Profile #:id has a verification payment (:status, Rs :amount, TID :tid). The verified profile already paid: check whether to refund it.' => 'پروفائل #:id پر تصدیقی ادائیگی موجود ہے (:status، Rs :amount، TID :tid)۔ تصدیق شدہ پروفائل پہلے ہی ادا کر چکی ہے: دیکھیں کہ رقم واپس کرنی ہے یا نہیں۔',
            'Two Nikah profiles, one verified: the verified profile stays as it is. Only its empty fields are filled from the pending one, new text (about, expectations, other preferences) is added under its own, and the pending profile\'s photos, interests, shortlists and proposals move to it. The pending profile is switched off as "Duplicate of #X". Both verified, or neither verified: not merged.' => 'دو نکاح پروفائلز، ایک تصدیق شدہ: تصدیق شدہ پروفائل ویسی ہی رہتی ہے۔ صرف اس کے خالی خانے دوسری پروفائل سے بھرے جاتے ہیں، نئی تحریر (تعارف، توقعات، دیگر پسند) اس کی اپنی تحریر کے نیچے لگ جاتی ہے، اور دوسری پروفائل کی تصاویر، دلچسپیاں، شارٹ لسٹ اور تجاویز اس میں آ جاتی ہیں۔ دوسری پروفائل "#X کی ڈپلیکیٹ" کے طور پر بند ہو جاتی ہے۔ دونوں تصدیق شدہ ہوں یا کوئی بھی نہ ہو: نہیں ملایا جاتا۔',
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
