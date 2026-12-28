<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for "one lead per person" (duplicate number / email
// refused with a link) and the admin's duplicate merge. Rows that already exist are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'This number or email is already on lead #:id (:name, :status, counselor: :counselor). Open that lead instead of adding it again.' => 'یہ نمبر یا ای میل پہلے سے لیڈ #:id پر موجود ہے (:name، :status، کونسلر: :counselor)۔ دوبارہ شامل کرنے کی بجائے وہی لیڈ کھولیں۔',
            'This client is already in the system' => 'یہ کلائنٹ پہلے سے سسٹم میں موجود ہے',
            'Open this lead' => 'یہ لیڈ کھولیں',
            'This lead is with another counselor. Ask the admin to move it to you instead of adding it again.' => 'یہ لیڈ کسی اور کونسلر کے پاس ہے۔ دوبارہ شامل کرنے کی بجائے ایڈمن سے کہیں کہ اسے آپ کو دے دے۔',
            'Duplicate leads' => 'دوہری لیڈز',
            'How merging works' => 'ملانا کیسے کام کرتا ہے',
            'Suggested keep' => 'رکھنے کی تجویز',
            'Merge into Keep' => 'رکھی جانے والی لیڈ میں ملائیں',
            'No duplicate leads. Every number and email is on one lead.' => 'کوئی دوہری لیڈ نہیں۔ ہر نمبر اور ای میل ایک ہی لیڈ پر ہے۔',
            'Pick the lead to keep from this group.' => 'اس گروپ میں سے رکھی جانے والی لیڈ چنیں۔',
            'Pick two different leads.' => 'دو الگ لیڈز چنیں۔',
            'Nothing was merged: these leads no longer share a number or email.' => 'کچھ نہیں ملایا گیا: ان لیڈز کا نمبر یا ای میل اب ایک جیسا نہیں۔',
            'Merged :ids into lead #:id.' => ':ids کو لیڈ #:id میں ملا دیا گیا۔',
            'Both leads have a different Nikah profile (#:a and #:b). These may be two different people: check before merging.' => 'دونوں لیڈز کی نکاح پروفائل الگ ہے (#:a اور #:b)۔ یہ دو الگ لوگ ہو سکتے ہیں: ملانے سے پہلے چیک کریں۔',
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
