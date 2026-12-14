<?php

use App\Models\Setting;
use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Owner, 14 Dec 2026: the person you send interest to sees your photo while
// deciding (if you allow photo sharing). Only interests sent from now on
// count, see App\Support\NikahPhotoAccess. Also Urdu for the new checkbox
// text and the profile share/copy buttons.
return new class extends Migration
{
    public const TEXT = [
        'Show my photo to people I send interest to, and to matches after interest is accepted' => 'جنہیں میں دلچسپی بھیجوں انہیں، اور دلچسپی قبول ہونے کے بعد رشتے کو میری تصویر دکھائی جائے',
        'Your photo is never shown in search. With this on, the person you send interest to can see it while deciding, and a match can see it once interest is accepted.' => 'آپ کی تصویر تلاش میں کبھی نظر نہیں آتی۔ یہ آن ہو تو جسے آپ دلچسپی بھیجیں وہ فیصلہ کرتے وقت اسے دیکھ سکتا ہے، اور دلچسپی قبول ہونے کے بعد رشتہ بھی اسے دیکھ سکتا ہے۔',
    ];

    public function up(): void
    {
        if (! Setting::get('nikah_photo_on_interest_from')) {
            Setting::set('nikah_photo_on_interest_from', now()->toDateTimeString(), 'nikah');
        }

        foreach (self::TEXT as $key => $value) {
            Translation::firstOrCreate(['locale' => 'ur', 'group' => 'db', 'key' => $key], ['value' => $value]);
        }
        Translation::forgetCachedTranslations('ur');
    }

    public function down(): void
    {
        Setting::where('key', 'nikah_photo_on_interest_from')->delete();
        Translation::forgetCachedTranslations('ur');
    }
};
