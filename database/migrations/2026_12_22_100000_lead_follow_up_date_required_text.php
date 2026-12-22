<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Owner, 22 Dec 2026: a lead set to "Follow-up" must carry the date of the
// next call, so it shows up in "Calls Due Today". Urdu for the counselor
// panel's validation message.
return new class extends Migration
{
    public const TEXT = [
        'Status is Follow-up: pick the date of the next call.' => 'اسٹیٹس فالو اپ ہے: اگلی کال کی تاریخ منتخب کریں۔',
    ];

    public function up(): void
    {
        foreach (self::TEXT as $key => $value) {
            Translation::firstOrCreate(['locale' => 'ur', 'group' => 'db', 'key' => $key], ['value' => $value]);
        }
        Translation::forgetCachedTranslations('ur');
    }

    public function down(): void
    {
        Translation::where('locale', 'ur')->where('group', 'db')->whereIn('key', array_keys(self::TEXT))->delete();
        Translation::forgetCachedTranslations('ur');
    }
};
