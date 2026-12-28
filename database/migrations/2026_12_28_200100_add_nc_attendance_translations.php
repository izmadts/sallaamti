<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 28 Dec 2026: Urdu for NC attendance (Online / Break / Offline, today's
// figures). Rows that already exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Are you still working?' => 'کیا آپ ابھی کام کر رہے ہیں؟',
            'Nothing has happened in the app for a while. Open it, or you go Offline in :minutes minutes.' => 'کافی دیر سے ایپ میں کوئی کام نہیں ہوا۔ ایپ کھولیں، ورنہ :minutes منٹ میں آپ آف لائن ہو جائیں گے۔',
            'Break' => 'وقفہ',
            'Online' => 'آن لائن',
            'Offline' => 'آف لائن',
            'On a break' => 'وقفے پر',
            'You are Online' => 'آپ آن لائن ہیں',
            'You are Offline' => 'آپ آف لائن ہیں',
            'You are Online. Have a good day of work!' => 'آپ آن لائن ہیں۔ اچھا کام کریں!',
            'You are on a break.' => 'آپ وقفے پر ہیں۔',
            'You are Offline.' => 'آپ آف لائن ہیں۔',
            'Prayer' => 'نماز',
            'Meal' => 'کھانا',
            'Personal work' => 'ذاتی کام',
            'Why are you taking a break?' => 'وقفہ کس لیے؟',
            'Please choose why you are taking a break.' => 'براہ کرم وقفے کی وجہ چنیں۔',
            'Go Online first, then take a break.' => 'پہلے آن لائن ہوں، پھر وقفہ لیں۔',
            'Go Online from the office, or ask the admin for permission.' => 'دفتر سے آن لائن ہوں، یا ایڈمن سے اجازت لیں۔',
            'Turn on location so we can check you are at the office, then press Online again.' => 'لوکیشن آن کریں تاکہ پتا چلے آپ دفتر میں ہیں، پھر دوبارہ آن لائن دبائیں۔',
            'Please read and accept how your work activity is recorded first.' => 'پہلے یہ پڑھ کر مان لیں کہ آپ کے کام کا ریکارڈ کیسے رکھا جاتا ہے۔',
            'How your work is recorded' => 'آپ کے کام کا ریکارڈ کیسے رکھا جاتا ہے',
            'While you work, the app records your activity: Online / Break / Offline, calls and status changes. Office counselors share their location only when they press Online. Nothing is tracked in secret.' => 'کام کے وقت ایپ آپ کی ایکٹیویٹی ریکارڈ کرتی ہے: آن لائن / وقفہ / آف لائن، کالز اور اسٹیٹس کی تبدیلی۔ دفتر والے کونسلر کی لوکیشن صرف آن لائن دباتے وقت لی جاتی ہے۔ چھپی ہوئی ٹریکنگ بالکل نہیں۔',
            'I understand' => 'میں سمجھ گیا/گئی',
            'Not now' => 'ابھی نہیں',
            'Press Online when you start work.' => 'کام شروع کرتے وقت آن لائن دبائیں۔',
            'No internet connection. Please try again.' => 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔',
            'Today' => 'آج',
            'Leads given today' => 'آج ملی لیڈز',
            'Leads touched today' => 'آج جن لیڈز پر کام کیا',
            'Verified today' => 'آج ویریفائیڈ',
            'Follow-ups left' => 'باقی فالو اپ',
            'Given today' => 'آج ملی',
            'Changed today' => 'آج بدلی',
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
