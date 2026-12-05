<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner (5 Dec 2026): site text should read like a person wrote it, so the
// long dashes were taken out of the public pages. Website translation keys are
// the English text itself, so the stored Urdu rows are renamed to the new
// English text (otherwise those lines would fall back to English), and the
// Urdu values lose their long dashes too.
return new class extends Migration
{
    public function up(): void
    {
        $map = json_decode(file_get_contents(database_path('data/humanized_translation_keys_2026_12_05.json')), true) ?: [];

        foreach ($map as $old => $new) {
            if ($old === $new) {
                continue;
            }
            $exists = DB::table('translations')->where('group', 'db')->where('key', $new)->pluck('locale')->all();
            DB::table('translations')->where('group', 'db')->where('key', $old)
                ->when($exists, fn ($q) => $q->whereNotIn('locale', $exists))
                ->update(['key' => $new]);
        }

        DB::table('translations')->where('locale', 'ur')->where('value', 'like', '%—%')->orderBy('id')
            ->each(function ($row) {
                DB::table('translations')->where('id', $row->id)
                    ->update(['value' => preg_replace('/\s*—\s*/u', '، ', $row->value)]);
            });

        Translation::updateOrCreate(
            ['locale' => 'ur', 'group' => 'db', 'key' => 'Join our WhatsApp group'],
            ['value' => 'ہمارا واٹس ایپ گروپ جوائن کریں']
        );

        Translation::forgetCachedTranslations('ur');
    }

    public function down(): void
    {
        // Text change only; nothing to undo safely.
    }
};
