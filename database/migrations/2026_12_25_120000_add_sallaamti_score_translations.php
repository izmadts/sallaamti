<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the Sallaamti Score on Nikah Browse (owner, 25 Dec 2026).
return new class extends Migration
{
    public const TEXT = [
        'Quran courses' => 'قرآن کورسز',
        'Score' => 'اسکور',
        'Your Sallaamti Score' => 'آپ کا سلامتی اسکور',
        'How to move up?' => 'اوپر کیسے آئیں؟',
        'Browse shows profiles by Sallaamti Score: match with you, Quran courses, a complete profile and recent activity. Money cannot buy a higher place.' => 'پروفائلز سلامتی اسکور کے حساب سے دکھائی جاتی ہیں: آپ سے میل، قرآن کورسز، مکمل پروفائل اور حال ہی میں ایکٹیو ہونا۔ پیسے دے کر کوئی اوپر نہیں آ سکتا۔',
        'Next Quran course for you' => 'آپ کا اگلا قرآن کورس',
        'Complete a Quran course: your profile moves up in Browse and the course shows on your card.' => 'قرآن کا کورس مکمل کریں: آپ کی پروفائل اوپر آئے گی اور کورس آپ کے کارڈ پر نظر آئے گا۔',
        'Fill in every field of your Nikah profile.' => 'اپنی نکاح پروفائل کے تمام خانے پُر کریں۔',
        'Add a photo (it stays hidden until you connect).' => 'تصویر لگائیں (رابطہ ہونے تک چھپی رہتی ہے)۔',
        'Open Sallaamti every day: active profiles show higher.' => 'روز سلامتی کھولیں: ایکٹیو پروفائلز اوپر نظر آتی ہیں۔',
        'Complete profile' => 'مکمل پروفائل',
        'Active on Sallaamti' => 'سلامتی پر ایکٹیو',
        'Match with the other person (up to 50 points) depends on their preferences.' => 'دوسرے شخص سے میل (50 پوائنٹس تک) اُن کی پسند پر منحصر ہے۔',
        'profiles found, sorted by Sallaamti Score' => 'پروفائلز ملیں، سلامتی اسکور کے حساب سے',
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
