<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Owner, 22 Dec 2026: "Follow-ups Due" is now "Calls Due Today" on the
// counselor panel too (it was mixed up with the "Follow-up" status). Urdu.
return new class extends Migration
{
    public const TEXT = [
        'Calls Due Today' => 'آج کی کالز',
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
