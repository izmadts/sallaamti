<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the donation transparency pages (7 Dec 2026).
return new class extends Migration
{
    public const TEXT = [
        'Where your donations go' => 'آپ کے عطیات کہاں جاتے ہیں',
        'Every fund, every expense, with receipts.' => 'ہر فنڈ، ہر خرچ، رسید کے ساتھ۔',
        'Every rupee given to Sallaamti goes into the fund the donor chose. Here is what came into each fund, what was spent and on what, with the receipts. Donors and the people helped are never named.' => 'سلامتی کو دیا گیا ہر روپیہ اسی فنڈ میں جاتا ہے جو عطیہ دینے والے نے چنا۔ یہاں ہر فنڈ میں کتنا آیا، کتنا اور کس چیز پر خرچ ہوا، رسیدوں کے ساتھ دیکھیں۔ عطیہ دینے والوں اور مدد پانے والوں کا نام کبھی نہیں دکھایا جاتا۔',
        'Received' => 'موصول',
        'Spent' => 'خرچ',
        'Left' => 'باقی',
        'used' => 'استعمال',
        'donations' => 'عطیات',
        'Monthly report' => 'ماہانہ رپورٹ',
        'Receipt' => 'رسید',
        'No expenses have been recorded yet.' => 'ابھی کوئی خرچ درج نہیں ہوا۔',
        'Where should your donation go?' => 'آپ کا عطیہ کس مد میں جائے؟',
        'See how each fund is spent' => 'دیکھیں ہر فنڈ کیسے خرچ ہوتا ہے',
        'Your donations are used in the order they arrive. Here you can see where each one went, with the receipt.' => 'آپ کے عطیات اسی ترتیب سے استعمال ہوتے ہیں جس ترتیب سے آتے ہیں۔ یہاں دیکھیں ہر عطیہ کہاں لگا، رسید کے ساتھ۔',
        "See every fund's account" => 'ہر فنڈ کا حساب دیکھیں',
        'Used' => 'استعمال ہوا',
        'Not used yet. You will get a notification when it is.' => 'ابھی استعمال نہیں ہوا۔ استعمال ہونے پر آپ کو اطلاع ملے گی۔',
        'Confirmed' => 'تصدیق شدہ',
        'Submitted' => 'جمع شدہ',
        'Rejected' => 'مسترد',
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
        Translation::forgetCachedTranslations('ur');
    }
};
