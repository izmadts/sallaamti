<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the volunteer conditions box (levels plan, 6 Dec 2026).
return new class extends Migration
{
    public const TEXT = [
        'To become a volunteer' => 'رضاکار بننے کے لیے',
        'Reach Level 5 on Sallaamti' => 'سلامتی پر لیول 5 تک پہنچیں',
        'Finish the 5 daily prayers challenge (40 days)' => 'پانچ وقت نماز کا چیلنج مکمل کریں (40 دن)',
        'Pass the required Quran courses' => 'ضروری قرآن کورس پاس کریں',
        'Log in to see your progress' => 'اپنی پیش رفت دیکھنے کے لیے لاگ ان کریں',
        'Conditions to apply' => 'درخواست کی شرائط',
        'Start' => 'شروع کریں',
        'The form opens once every condition is complete.' => 'تمام شرائط پوری ہونے پر فارم کھل جائے گا۔',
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
