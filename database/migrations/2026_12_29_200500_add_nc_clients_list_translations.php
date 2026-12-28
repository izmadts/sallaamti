<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 29 Dec 2026: Urdu for the counselor / CR client list laid out like
// Admin > Leads, and the member's "every member must be verified" note.
// Rows that already exist (any letter case) are left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'How to work a lead: the steps' => 'لیڈ پر کام کیسے کریں: مراحل',
            'Tap to open' => 'کھولنے کے لیے ٹیپ کریں',
            'New: the office gave you this client. Call or WhatsApp them the same day.' => 'نئی: آفس نے یہ کلائنٹ آپ کو دیا ہے۔ اسی دن کال یا واٹس ایپ کریں۔',
            'After the call: no answer or call again later → Follow-up (with the next call date). Wrong number or not interested → Closed (write the reason; the admin approves it).' => 'کال کے بعد: جواب نہ ملے یا بعد میں کال کرنی ہو → فالو اپ (اگلی کال کی تاریخ کے ساتھ)۔ غلط نمبر یا دلچسپی نہیں → بند (وجہ لکھیں؛ ایڈمن منظور کرے گا)۔',
            'Automatic, do not set these by hand: Account Created → Profile · Payment Pending → Verified. Use 💍 Make profile to make the client\'s Nikah profile.' => 'خودکار، انہیں ہاتھ سے نہ بدلیں: اکاؤنٹ بن گیا ← پروفائل · ادائیگی باقی ← تصدیق شدہ۔ کلائنٹ کی نکاح پروفائل بنانے کے لیے 💍 پروفائل بنائیں استعمال کریں۔',
            'Every day: open the red 📞 Calls Due Today card, call each one, then set a new date or change the status.' => 'روزانہ: سرخ 📞 آج کی کالیں کارڈ کھولیں، ہر ایک کو کال کریں، پھر نئی تاریخ دیں یا اسٹیٹس بدلیں۔',
            'All leads' => 'تمام لیڈز',
            'Numbers below follow the filters you picked.' => 'نیچے کے نمبر آپ کے چنے ہوئے فلٹرز کے مطابق ہیں۔',
            'Clear filters' => 'فلٹر ہٹائیں',
            'follow-up date today or earlier, any status' => 'فالو اپ کی تاریخ آج یا پہلے، کوئی بھی اسٹیٹس',
            'Proposals out' => 'بھیجے گئے رشتے',
            'Package Payment Due' => 'پیکج کی ادائیگی باقی',
            'Calls today' => 'آج کی کالیں',
            'System sets this automatically from the account/profile' => 'یہ سسٹم اکاؤنٹ/پروفائل سے خود لگاتا ہے',
            'Set by you' => 'آپ لگاتے ہیں',
            'Search & filters' => 'تلاش اور فلٹر',
            'on' => 'آن',
            'Search (name, phone, email)' => 'تلاش (نام، فون، ای میل)',
            'selected' => 'منتخب',
            'Follow-up date' => 'فالو اپ کی تاریخ',
            'All Cities' => 'تمام شہر',
            'Payment Due' => 'ادائیگی باقی',
            'No clients match your filters.' => 'ان فلٹرز سے کوئی کلائنٹ نہیں ملا۔',
            'Lead for · From' => 'لیڈ کس لیے · کہاں سے',
            'Assigned' => 'کس کے پاس',
            'Has profile' => 'پروفائل بنی ہے',
            'Consent Given' => 'رضامندی دے دی',
            'Every member must be verified' => 'ہر ممبر کا تصدیق شدہ ہونا ضروری ہے',
            'Verification is required for every member. This step shows your seriousness: only serious, verified members can see profiles and send proposals, so families can trust each other. After you are verified, the next step is a Nikah Counselor if you want one.' => 'ہر ممبر کے لیے تصدیق ضروری ہے۔ یہ قدم آپ کی سنجیدگی کے لیے ہے: صرف سنجیدہ اور تصدیق شدہ ممبر ہی پروفائلز دیکھ سکتے اور رشتے بھیج سکتے ہیں، تاکہ خاندان ایک دوسرے پر بھروسہ کر سکیں۔ تصدیق کے بعد اگلا قدم: اگر آپ چاہیں تو نکاح کونسلر کی خدمات۔',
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
