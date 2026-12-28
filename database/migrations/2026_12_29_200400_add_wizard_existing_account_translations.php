<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for the wizard's "already registered" details and the
// client's existing account being used. Rows that already exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Already registered: :name (:login), Nikah profile #:id.' => 'پہلے سے رجسٹرڈ: :name (:login)، نکاح پروفائل #:id۔',
            'Already registered: :name (:login), no Nikah profile yet.' => 'پہلے سے رجسٹرڈ: :name (:login)، ابھی نکاح پروفائل نہیں بنی۔',
            'Client of :counselor.' => ':counselor کا کلائنٹ۔',
            'The entry that already has this number' => 'وہ اندراج جس پر یہ نمبر پہلے سے موجود ہے',
            'Open that profile' => 'وہ پروفائل کھولیں',
            'Open that client' => 'وہ کلائنٹ کھولیں',
            'If this is the same person, do not make a second profile: ask the admin to link it to this client.' => 'اگر یہ وہی شخص ہے تو دوسری پروفائل نہ بنائیں: ایڈمن سے کہیں کہ اسے اس کلائنٹ سے جوڑ دے۔',
            'This client already had a Sallaamti account with a Nikah profile (#:id). It is now linked to this client.' => 'اس کلائنٹ کا پہلے سے سلامتی اکاؤنٹ اور نکاح پروفائل (#:id) موجود تھی۔ اب وہ اس کلائنٹ سے جوڑ دی گئی ہے۔',
            'This client already has a Sallaamti account (:login). The profile will be made on that account; no new login is created.' => 'اس کلائنٹ کا پہلے سے سلامتی اکاؤنٹ (:login) موجود ہے۔ پروفائل اسی اکاؤنٹ پر بنے گی؛ نیا لاگ اِن نہیں بنے گا۔',
        ];
        $have = DB::table('translations')->where('locale', 'ur')->where('group', 'db')
            ->pluck('key')->map(fn ($k) => mb_strtolower($k))->flip();
        $now = now();
        $insert = [];
        foreach ($rows as $key => $value) {
            if (! $have->has(mb_strtolower($key))) {
                $insert[] = ['locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        if ($insert) {
            DB::table('translations')->insertOrIgnore($insert);
        }
        rescue(fn () => \App\Models\Translation::forgetCachedTranslations('ur'), null, false);
    }

    public function down(): void
    {
    }
};
