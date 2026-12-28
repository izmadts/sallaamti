<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for the lead facts NCs now see, the close reasons
// (Wrong Number / Not Interested are no longer statuses) and Registered. Rows that already
// exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Wrong number' => 'غلط نمبر',
            'Not interested' => 'دلچسپی نہیں',
            'Phone always off / no answer' => 'فون ہمیشہ بند / جواب نہیں',
            'Already married / rishta done' => 'پہلے ہی شادی / رشتہ ہو گیا',
            'Account made: Account Created, Payment Pending, Verified' => 'اکاؤنٹ بن گیا: اکاؤنٹ بنا، فیس باقی، ویریفائیڈ',
            'Profile verified' => 'پروفائل ویریفائیڈ',
            'Profile rejected' => 'پروفائل مسترد',
            'Profile pending' => 'پروفائل زیر التوا',
            'Fee due' => 'فیس باقی',
            'Fee sent, admin checking' => 'فیس بھیج دی، ایڈمن چیک کر رہا ہے',
            'Package payment sent' => 'پیکج کی ادائیگی بھیج دی',
            'Matched' => 'رشتہ طے',
            'Proposal Sent' => 'پروپوزل بھیج دیا',
            'Shortlisted' => 'شارٹ لسٹ',
            'Requirements Set' => 'پسند لکھ دی',
            'When the lead was made' => 'لیڈ کب بنی',
            'Given to the counselor on' => 'کونسلر کو کب ملی',
            'Follow-ups' => 'فالو اپ',
            'No profile yet' => 'ابھی پروفائل نہیں',
            'Profile deleted' => 'پروفائل حذف',
            'Full profile' => 'پوری پروفائل',
            'The admin is checking the fee receipt.' => 'ایڈمن فیس کی رسید چیک کر رہا ہے۔',
            'Lead for' => 'لیڈ کس لیے',
            'Looking for' => 'کس کے لیے',
            'Pick the date of the next call (or choose Closed).' => 'اگلی کال کی تاریخ چنیں (یا بند کریں)۔',
            'After each call press "Call done? Update": choose what happened and the next call date. The client leaves today\'s list. Closed removes them for good.' => 'ہر کال کے بعد "کال ہو گئی؟ اپڈیٹ" دبائیں: کیا ہوا اور اگلی کال کی تاریخ چنیں۔ کلائنٹ آج کی لسٹ سے ہٹ جائے گا۔ بند کرنے سے ہمیشہ کے لیے ہٹ جاتا ہے۔',
            'Leads closed (wrong number, not interested, ...) with the admin\'s approval.' => 'ایڈمن کی منظوری سے بند ہونے والی لیڈز (غلط نمبر، دلچسپی نہیں، ...)۔',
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
