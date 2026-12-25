<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the counselor change request message (owner, 25 Dec 2026).
return new class extends Migration
{
    public const TEXT = [
        'Your request is sent to the Sallaamti office. Your counselor changes once the admin approves it; until then :name stays your counselor.' => 'آپ کی درخواست سلامتی آفس کو بھیج دی گئی ہے۔ ایڈمن کی منظوری کے بعد آپ کا کاؤنسلر بدلے گا؛ تب تک :name ہی آپ کے کاؤنسلر رہیں گے۔',
        'your current counselor' => 'آپ کے موجودہ کاؤنسلر',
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
