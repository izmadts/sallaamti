<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the Digital Skills certificate fee step (owner, 25 Dec 2026).
return new class extends Migration
{
    public const TEXT = [
        'Pay the one-time certificate fee first. Your final test opens once our team confirms it.' => 'پہلے ایک بار کی سرٹیفکیٹ فیس ادا کریں۔ ٹیم کی تصدیق کے بعد آپ کا فائنل ٹیسٹ کھل جائے گا۔',
        'Certificate fee: Rs :amount (one time). Your final test opens after our team confirms it.' => 'سرٹیفکیٹ فیس: :amount روپے (ایک بار)۔ ٹیم کی تصدیق کے بعد آپ کا فائنل ٹیسٹ کھل جائے گا۔',
        'Your payment is awaiting review.' => 'آپ کی ادائیگی ٹیم کے پاس تصدیق کے لیے ہے۔',
        'View payment status' => 'ادائیگی کی صورتحال دیکھیں',
        'Pay certificate fee' => 'سرٹیفکیٹ فیس ادا کریں',
        'Certificate fee' => 'سرٹیفکیٹ فیس',
        'One-time fee for the final test and your certificate. The lessons stay free.' => 'فائنل ٹیسٹ اور سرٹیفکیٹ کی ایک بار کی فیس۔ اسباق مفت ہی رہیں گے۔',
        'Your certificate fee is confirmed.' => 'آپ کی سرٹیفکیٹ فیس کی تصدیق ہو گئی ہے۔',
        'Go to the final test' => 'فائنل ٹیسٹ پر جائیں',
        'We will notify you once it is confirmed. Then your final test opens.' => 'تصدیق ہوتے ہی ہم آپ کو بتا دیں گے، پھر آپ کا فائنل ٹیسٹ کھل جائے گا۔',
        "Your last payment proof wasn't accepted." => 'آپ کا پچھلا ادائیگی کا ثبوت قبول نہیں ہوا۔',
        'Send the fee to one of these accounts' => 'فیس ان میں سے کسی ایک اکاؤنٹ میں بھیجیں',
        'Upload the payment screenshot' => 'ادائیگی کا اسکرین شاٹ اپ لوڈ کریں',
        'Payment method' => 'ادائیگی کا طریقہ',
        'Transaction ID (optional)' => 'ٹرانزیکشن آئی ڈی (اختیاری)',
        'Payment screenshot' => 'ادائیگی کا اسکرین شاٹ',
        'Submit payment proof' => 'ادائیگی کا ثبوت بھیجیں',
        'Back to the course' => 'کورس پر واپس',
    ];

    public function up(): void
    {
        foreach (self::TEXT as $key => $value) {
            Translation::updateOrCreate(['locale' => 'ur', 'group' => 'db', 'key' => $key], ['value' => $value]);
        }
        Translation::forgetCachedTranslations('ur');
    }

    public function down(): void
    {
        Translation::where('locale', 'ur')->where('group', 'db')->whereIn('key', array_keys(self::TEXT))->delete();
        Translation::forgetCachedTranslations('ur');
    }
};
