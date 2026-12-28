<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for the NC dashboard ("My work" with periods) and the
// customer-service check (CR checks, the admin verifies). Rows that already
// exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'My work' => 'میرا کام',
            'Today' => 'آج',
            'Yesterday' => 'کل',
            'This week' => 'اس ہفتے',
            'Last week' => 'پچھلے ہفتے',
            'Last 7 days' => 'پچھلے 7 دن',
            'Last 28 days' => 'پچھلے 28 دن',
            'This month' => 'اس مہینے',
            'Last month' => 'پچھلے مہینے',
            'Custom dates' => 'اپنی تاریخیں',
            'From' => 'سے',
            'To' => 'تک',
            'compared with' => 'مقابلہ',
            'before' => 'پہلے',
            'What happened in this period' => 'اس مدت میں کیا ہوا',
            'Your leads right now' => 'اس وقت آپ کی لیڈز',
            'Verified against your target' => 'ہدف کے مقابلے میں ویریفائیڈ',
            'Target: :n verified a day.' => 'ہدف: روزانہ :n ویریفائیڈ۔',
            ':n clients' => ':n کلائنٹس',
            'Only clients still with you are listed; closed or moved ones are counted on the dashboard but not shown.' => 'یہاں صرف وہ کلائنٹس ہیں جو ابھی آپ کے پاس ہیں؛ بند یا منتقل ہونے والے ڈیش بورڈ پر گنے جاتے ہیں مگر یہاں نظر نہیں آتے۔',
            'Leads given to you' => 'آپ کو ملنے والی لیڈز',
            'New leads the office gave you in this period.' => 'اس مدت میں دفتر نے آپ کو جو نئی لیڈز دیں۔',
            'Leads you reached for the first time (call or WhatsApp).' => 'وہ لیڈز جن سے آپ کا پہلی بار رابطہ ہوا (کال یا واٹس ایپ)۔',
            'Put on follow-up' => 'فالو اپ پر ڈالیں',
            'Leads you moved to Follow-up, to call again.' => 'وہ لیڈز جنہیں آپ نے دوبارہ کال کے لیے فالو اپ پر ڈالا۔',
            'Account created' => 'اکاؤنٹ بن گیا',
            'Clients who made their account on Sallaamti.' => 'وہ کلائنٹس جنہوں نے سلامتی پر اکاؤنٹ بنایا۔',
            'Profile made, payment pending' => 'پروفائل بن گئی، فیس باقی',
            'Clients who filled their profile; the fee is still to come.' => 'وہ کلائنٹس جنہوں نے پروفائل بھر دی؛ فیس ابھی آنی ہے۔',
            'Clients whose fee was confirmed and profile verified. This is your target.' => 'وہ کلائنٹس جن کی فیس کنفرم اور پروفائل ویریفائی ہو گئی۔ یہی آپ کا ہدف ہے۔',
            'Leads closed (Not interested, Wrong number, Closed) with the admin\'s approval.' => 'ایڈمن کی منظوری سے بند ہونے والی لیڈز (دلچسپی نہیں، غلط نمبر، بند)۔',
            'Times you pressed Call.' => 'آپ نے کتنی بار کال دبایا۔',
            'Times you opened WhatsApp with a client.' => 'آپ نے کتنی بار کلائنٹ کے ساتھ واٹس ایپ کھولا۔',
            'Leads worked on' => 'جن لیڈز پر کام ہوا',
            'Different leads you opened, called, messaged or updated.' => 'مختلف لیڈز جنہیں آپ نے کھولا، کال کی، میسج کیا یا اپڈیٹ کیا۔',
            'late' => 'دیر سے',
            'How it works' => 'طریقہ کار',
            'Open the receipt: is the amount right, is the transaction ID real, is it not used on another profile?' => 'رسید کھولیں: کیا رقم صحیح ہے، ٹرانزیکشن آئی ڈی اصلی ہے، کسی اور پروفائل پر تو استعمال نہیں ہوئی؟',
            'Open the profile: name, age, city and photo look real?' => 'پروفائل کھولیں: نام، عمر، شہر اور تصویر اصلی لگتے ہیں؟',
            'All good: press "Checked". Something wrong: press "Problem" and write what.' => 'سب ٹھیک ہو تو "چیک ہو گیا" دبائیں۔ کچھ غلط ہو تو "مسئلہ" دبا کر لکھیں کیا۔',
            'The admin then confirms the payment and verifies the profile.' => 'اس کے بعد ایڈمن فیس کنفرم کر کے پروفائل ویریفائی کرتا ہے۔',
            'Checked' => 'چیک ہو گیا',
            'Checked, all good' => 'چیک ہو گیا، سب ٹھیک',
            'Problem' => 'مسئلہ',
            'Open profile' => 'پروفائل کھولیں',
            'Ref' => 'حوالہ',
            'Receipt' => 'رسید',
            'Payment confirmed by admin' => 'ایڈمن نے فیس کنفرم کر دی',
            'Payment not confirmed yet' => 'فیس ابھی کنفرم نہیں ہوئی',
            'This receipt or transaction ID is also on profile' => 'یہی رسید یا ٹرانزیکشن آئی ڈی اس پروفائل پر بھی ہے',
            'What is wrong? e.g. amount is less, receipt is old, photo is not real' => 'کیا غلط ہے؟ مثلاً رقم کم ہے، رسید پرانی ہے، تصویر اصلی نہیں',
            'Marked as checked. The admin will confirm and verify it.' => 'چیک ہو گیا۔ ایڈمن کنفرم کر کے ویریفائی کرے گا۔',
            'Problem noted. The admin will see your note before deciding.' => 'مسئلہ لکھ لیا گیا۔ فیصلے سے پہلے ایڈمن آپ کا نوٹ دیکھے گا۔',
            'This profile has already been decided by the admin.' => 'اس پروفائل کا فیصلہ ایڈمن پہلے ہی کر چکا ہے۔',
            'Verify queue' => 'ویریفائی قطار',
            'Nothing waiting. Every client with a receipt is verified.' => 'کچھ باقی نہیں۔ رسید والے سب کلائنٹس ویریفائی ہو چکے ہیں۔',
            'Only customer service can do this.' => 'یہ کام صرف کسٹمر سروس کر سکتی ہے۔',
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
