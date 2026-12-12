<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the shared nikah wizard (12 Dec 2026): Khula, height in feet and
// inches, the new step names, guardian relation, required partner
// preferences with "Any", and the education N/A / Other choices.
// firstOrCreate: a row an admin already edited is left as it is.
return new class extends Migration
{
    public const TEXT = [
        'Khula' => 'خلع یافتہ',
        'e.g. 6 ft 2 in' => 'مثلاً 6 فٹ 2 انچ',
        'Any' => 'کوئی بھی',
        'Basic Info' => 'بنیادی معلومات',
        'Deen & Education' => 'دین اور تعلیم',
        'Family & Guardian' => 'خاندان اور سرپرست',
        'About & Partner Preferences' => 'آپ کے بارے میں اور شریکِ حیات کی ترجیحات',
        'Photo & Visibility' => 'تصویر اور پروفائل کی نمائش',
        'Next: Deen & Education' => 'اگلا: دین اور تعلیم',
        'Next: Family & Guardian' => 'اگلا: خاندان اور سرپرست',
        'Next: About & Partner Preferences' => 'اگلا: آپ کے بارے میں اور ترجیحات',
        'Next: Photo & Visibility' => 'اگلا: تصویر اور نمائش',
        'Guardian (Wali)' => 'سرپرست (ولی)',
        'Required for Nikah profiles. Your guardian is your point of contact for serious matches.' => 'نکاح پروفائل کے لیے ضروری ہے۔ سنجیدہ رشتوں کے لیے آپ کا سرپرست ہی رابطے کا ذریعہ ہوگا۔',
        "Guardian's relation to you" => 'سرپرست کا آپ سے رشتہ',
        'Who is your guardian to you? Pick Self if you are your own guardian.' => 'آپ کا سرپرست آپ کا کیا لگتا ہے؟ اگر آپ اپنے سرپرست خود ہیں تو "خود" چنیں۔',
        'Self' => 'خود',
        'Self (I am my own guardian)' => 'خود (میں اپنا سرپرست خود ہوں)',
        'e.g. Cousin' => 'مثلاً کزن',
        'Taken from your account. You can change it in your account profile.' => 'یہ آپ کے اکاؤنٹ سے لیا گیا ہے۔ اسے آپ اپنے اکاؤنٹ پروفائل میں بدل سکتے ہیں۔',
        'N/A' => 'لاگو نہیں',
        'Please write your education' => 'اپنی تعلیم لکھیں',
        'Partner Preferences' => 'شریکِ حیات کی ترجیحات',
        'Age range, sect and marital status are required. The rest is optional.' => 'عمر کی حد، مسلک اور ازدواجی حیثیت ضروری ہیں۔ باقی اختیاری ہے۔',
        'Pick one or more, or Any.' => 'ایک یا زیادہ چنیں، یا "کوئی بھی"۔',
        'Please choose at least one option.' => 'کم از کم ایک آپشن چنیں۔',
        'Please choose from the list.' => 'فہرست میں سے چنیں۔',
        'These help us match you with someone at a similar stage of practice: Sect, education and profession are required, the rest are optional, but the more you share, the better your matches.' => 'ان سے ہم آپ کو دینی لحاظ سے ملتے جلتے رشتے دکھا سکتے ہیں: مسلک، تعلیم اور پیشہ ضروری ہیں، باقی اختیاری ہیں، لیکن آپ جتنا زیادہ بتائیں گے، رشتے اتنے بہتر ملیں گے۔',
        'CNIC Verification Submitted' => 'شناختی کارڈ کی تصدیق جمع ہو گئی',
        'CNIC Number (Optional)' => 'شناختی کارڈ نمبر (اختیاری)',
        'Your CNIC details are locked and cannot be changed here. If you need to update your CNIC, please contact support.' => 'آپ کے شناختی کارڈ کی تفصیل محفوظ ہے اور یہاں تبدیل نہیں ہو سکتی۔ اگر اسے بدلنا ہو تو سپورٹ سے رابطہ کریں۔',
        'Allow my photo to be shared with a match after mutual interest is accepted' => 'دونوں طرف سے دلچسپی قبول ہونے کے بعد میری تصویر رشتے کو دکھانے کی اجازت ہے',
        'This also updates their account — used for opposite-gender matching.' => 'اس سے ان کا اکاؤنٹ بھی اپ ڈیٹ ہو جاتا ہے، جو مخالف جنس کے رشتے دکھانے میں استعمال ہوتا ہے۔',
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
