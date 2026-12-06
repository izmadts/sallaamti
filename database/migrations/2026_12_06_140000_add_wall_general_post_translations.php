<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the new Wall text: general posts, the Following filter, Like and
// Love (levels plan, 6 Dec 2026).
return new class extends Migration
{
    public const TEXT = [
        'Your post is on the Wall.' => 'آپ کی پوسٹ وال پر لگ گئی۔',
        'Your post has been sent and will appear once our team reviews it.' => 'آپ کی پوسٹ بھیج دی گئی ہے۔ ٹیم کے دیکھنے کے بعد وال پر آئے گی۔',
        "What's on your mind?" => 'کچھ لکھیں...',
        'General post' => 'عام پوسٹ',
        'Dua request' => 'دعا کی درخواست',
        'Following' => 'جنہیں میں فالو کرتا ہوں',
        "Members at Level 3 and above post straight to the Wall. Newer members' posts are checked by our team first." => 'لیول 3 اور اس سے اوپر کے ممبرز کی پوسٹ سیدھی وال پر لگتی ہے۔ نئے ممبرز کی پوسٹ پہلے ہماری ٹیم دیکھتی ہے۔',
        'Like' => 'پسند',
        'Love' => 'محبت',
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
