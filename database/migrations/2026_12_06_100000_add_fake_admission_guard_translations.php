<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the messages added against fake Quran admissions (6 Dec 2026).
return new class extends Migration
{
    public const TEXT = [
        'Please enter a real WhatsApp number, so we can send you the class link.' => 'براہ کرم اپنا اصل واٹس ایپ نمبر لکھیں تاکہ ہم آپ کو کلاس کا لنک بھیج سکیں۔',
        'We could not confirm this submission. Please try again.' => 'ہم اس فارم کی تصدیق نہیں کر سکے۔ براہ کرم دوبارہ کوشش کریں۔',
        'You have sent the most admissions allowed for today. Please try again tomorrow, or contact us on WhatsApp.' => 'آج کے لیے آپ زیادہ سے زیادہ داخلے بھیج چکے ہیں۔ براہ کرم کل دوبارہ کوشش کریں یا واٹس ایپ پر ہم سے رابطہ کریں۔',
        'We could not confirm this sign-up. Please try again.' => 'ہم اس رجسٹریشن کی تصدیق نہیں کر سکے۔ براہ کرم دوبارہ کوشش کریں۔',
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
