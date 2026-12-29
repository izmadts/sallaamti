<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for Wall Report and comment checks (W1 + W2).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Report' => 'رپورٹ کریں',
            'Indecent or immoral' => 'بے حیائی یا غیر اخلاقی',
            'Abuse or insults' => 'گالی یا بدتمیزی',
            'Fraud or asking for money' => 'دھوکا یا پیسے مانگنا',
            'Spam or advertising' => 'اسپیم یا اشتہار',
            'Wrong religious information' => 'غلط دینی بات',
            'Something else' => 'کچھ اور',
            'Why should our team look at this?' => 'ہماری ٹیم اسے کیوں دیکھے؟',
            'Anything to add? (optional)' => 'کچھ اور بتانا ہے؟ (اختیاری)',
            'Send report' => 'رپورٹ بھیجیں',
            'Cancel' => 'منسوخ',
            'Something went wrong. Please try again.' => 'کچھ غلط ہو گیا۔ دوبارہ کوشش کریں۔',
            'This post or comment is no longer on the Wall.' => 'یہ پوسٹ یا کمنٹ اب وال پر نہیں ہے۔',
            'Choose why you are reporting it.' => 'بتائیں کہ آپ رپورٹ کیوں کر رہے ہیں۔',
            'You cannot report your own post or comment.' => 'آپ اپنی پوسٹ یا کمنٹ کو رپورٹ نہیں کر سکتے۔',
            'You cannot post on the Wall until :date.' => 'آپ :date تک وال پر پوسٹ یا کمنٹ نہیں کر سکتے۔',
            'Your comment has a link or a phone number, so our team will check it before it shows.' => 'آپ کے کمنٹ میں لنک یا فون نمبر ہے، اس لیے ہماری ٹیم دیکھنے کے بعد اسے دکھائے گی۔',
            'You have already reported this. Our team will look at it.' => 'آپ یہ پہلے ہی رپورٹ کر چکے ہیں۔ ہماری ٹیم اسے دیکھے گی۔',
            'Thank you. Our team will look at it.' => 'شکریہ۔ ہماری ٹیم اسے دیکھے گی۔',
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
