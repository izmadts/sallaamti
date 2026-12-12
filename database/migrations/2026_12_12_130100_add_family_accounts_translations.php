<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for "Make a profile for my son/daughter" (12 Dec 2026).
// firstOrCreate: a row an admin already edited is left as it is.
return new class extends Migration
{
    public const TEXT = [
        'Son / Daughter Profiles' => 'بیٹے / بیٹی کی پروفائلز',
        'Make a nikah profile for your son or daughter' => 'اپنے بیٹے یا بیٹی کی نکاح پروفائل بنائیں',
        'Each son or daughter gets their own account. You manage it from here: tap "Open" to fill in their profile, browse and reply to interests on their behalf, then switch back to your own account.' => 'ہر بیٹے یا بیٹی کا اپنا الگ اکاؤنٹ بنتا ہے۔ آپ اسے یہیں سے چلائیں گے: "کھولیں" دبا کر ان کی پروفائل بھریں، ان کی طرف سے رشتے دیکھیں اور دلچسپیوں کا جواب دیں، پھر اپنے اکاؤنٹ میں واپس آ جائیں۔',
        'Your son/daughter accounts' => 'آپ کے بیٹے / بیٹی کے اکاؤنٹس',
        'No nikah profile yet' => 'ابھی نکاح پروفائل نہیں بنی',
        'Profile started' => 'پروفائل شروع ہو گئی',
        'Verified' => 'تصدیق شدہ',
        'Open' => 'کھولیں',
        'You have not added a son or daughter yet.' => 'آپ نے ابھی کوئی بیٹا یا بیٹی شامل نہیں کیا۔',
        'Add a son or daughter' => 'بیٹا یا بیٹی شامل کریں',
        'Their full name' => 'ان کا پورا نام',
        'Son or daughter?' => 'بیٹا یا بیٹی؟',
        'Son' => 'بیٹا',
        'Daughter' => 'بیٹی',
        'Their email (optional)' => 'ان کی ای میل (اختیاری)',
        'Their phone (optional)' => 'ان کا فون نمبر (اختیاری)',
        'Their own email or phone is only needed if they will also log in themselves one day. It must not already be used by another account (yours included).' => 'ان کی اپنی ای میل یا فون صرف تب چاہیے اگر وہ کبھی خود بھی لاگ ان کریں گے۔ یہ کسی اور اکاؤنٹ (آپ کے اپنے سمیت) میں پہلے سے استعمال نہ ہو۔',
        'Create account' => 'اکاؤنٹ بنائیں',
        'Account created for :name.' => ':name کا اکاؤنٹ بن گیا۔',
        'Account created for :name. Tap "Open" to make their nikah profile.' => ':name کا اکاؤنٹ بن گیا۔ ان کی نکاح پروفائل بنانے کے لیے "کھولیں" دبائیں۔',
        "You are now managing :name's account." => 'اب آپ :name کا اکاؤنٹ چلا رہے ہیں۔',
        "You are managing :name's account." => 'آپ :name کا اکاؤنٹ چلا رہے ہیں۔',
        'Switch back to my account' => 'اپنے اکاؤنٹ میں واپس جائیں',
        'Welcome back, :name.' => 'خوش آمدید، :name۔',
        'This account is not one of your son/daughter profiles.' => 'یہ اکاؤنٹ آپ کے بیٹے / بیٹی کی پروفائلز میں سے نہیں ہے۔',
        'This account has been deactivated. Please contact support.' => 'یہ اکاؤنٹ بند کر دیا گیا ہے۔ براہ کرم سپورٹ سے رابطہ کریں۔',
        'A son or daughter account cannot add more profiles. Switch back to the parent account first.' => 'بیٹے / بیٹی کے اکاؤنٹ سے مزید پروفائلز نہیں بن سکتیں۔ پہلے والدین کے اکاؤنٹ میں واپس جائیں۔',
        'You have reached the limit of :count son/daughter profiles.' => 'آپ بیٹے / بیٹی کی :count پروفائلز کی حد تک پہنچ گئے ہیں۔',
        'You are using a son/daughter account. Switch back to the parent account to manage profiles.' => 'آپ بیٹے / بیٹی کا اکاؤنٹ استعمال کر رہے ہیں۔ پروفائلز سنبھالنے کے لیے والدین کے اکاؤنٹ میں واپس جائیں۔',
        'Making this profile for your son or daughter? Give them their own account.' => 'یہ پروفائل اپنے بیٹے یا بیٹی کے لیے بنا رہے ہیں؟ ان کا الگ اکاؤنٹ بنائیں۔',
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
