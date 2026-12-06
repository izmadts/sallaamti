<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

// Urdu for the profile, privacy, invite and daily task text on the website
// (owner, 6 Dec 2026: every new feature in English and Urdu).
return new class extends Migration
{
    public const TEXT = [
        'Level' => 'لیول',
        'Member since' => 'رکن از',
        'followers' => 'فالوورز',
        'following' => 'کو فالو کرتے ہیں',
        'Unblock' => 'بلاک ختم کریں',
        'Ask to follow' => 'فالو کی درخواست',
        'Follow' => 'فالو کریں',
        'Request sent · Cancel' => 'درخواست بھیجی گئی · واپس لیں',
        'Unmute' => 'میوٹ ختم کریں',
        'Following ✓' => 'فالو ہو رہا ہے ✓',
        'Mute' => 'میوٹ',
        'Blocking ends following both ways. Continue?' => 'بلاک کرنے سے دونوں طرف کا فالو ختم ہو جائے گا۔ جاری رکھیں؟',
        'Block' => 'بلاک',
        'Profile and privacy settings' => 'پروفائل اور پرائیویسی کی ترتیبات',
        'Only followers can see this profile.' => 'یہ پروفائل صرف فالوورز دیکھ سکتے ہیں۔',
        'From the Sallaamti administration' => 'سلامتی کی انتظامیہ کی طرف سے',
        'Supporter of Sallaamti' => 'سلامتی کے معاون',
        'Activities' => 'سرگرمیاں',
        'Certificates' => 'سرٹیفکیٹ',
        'Verify' => 'تصدیق دیکھیں',
        'Badges' => 'بیجز',
        'Posts' => 'پوسٹس',
        'reactions' => 'ردعمل',
        'comments' => 'تبصرے',
        'No posts yet.' => 'ابھی کوئی پوسٹ نہیں۔',
        'Everyone' => 'سب',
        'Only followers' => 'صرف فالوورز',
        'Nobody' => 'کوئی نہیں',
        'Profile and privacy' => 'پروفائل اور پرائیویسی',
        'Choose what other members see on your profile. Nikah, counseling and donation amounts are never shown to anyone.' => 'دوسرے ممبر آپ کی پروفائل پر کیا دیکھیں۔ نکاح، کاؤنسلنگ اور عطیات کی رقم کبھی کسی کو نہیں دکھتی۔',
        'See my profile' => 'اپنی پروفائل دیکھیں',
        'Follow requests' => 'فالو کی درخواستیں',
        'Accept' => 'قبول',
        'Decline' => 'رد',
        'Who can see my profile' => 'میری پروفائل کون دیکھے',
        'Who can see my photo' => 'میری تصویر کس کو دکھے',
        'Who can follow me' => 'مجھے کون فالو کرے',
        'Anyone' => 'کوئی بھی',
        'Only with my approval' => 'صرف میری اجازت سے',
        'Show my level, certificates and badges' => 'میرا لیول، سرٹیفکیٹ اور بیجز دکھائیں',
        'Show my donor badges (the amount is never shown)' => 'عطیہ کے بیجز دکھائیں (رقم کبھی نہیں دکھتی)',
        'Post on the Wall when I finish a course, reach a new level or get a badge (only when everyone can see my profile)' => 'کورس مکمل ہونے، نئے لیول یا اعزاز پر وال پر خودکار پوسٹ (صرف جب پروفائل سب کے لیے ہو)',
        'Saved.' => 'محفوظ ہو گیا۔',
        'Bring your friends to Sallaamti' => 'دوستوں کو سلامتی پر لائیں',
        'When a friend joins with your link you get 10 stars, 20 more after their first lesson, and 30 when their Nikah profile is verified or they make a first donation. Your friend gets 10 welcome stars. When you share a Wall post, each new person who opens it gives you 1 star (up to 5 a day).' => 'آپ کے لنک سے دوست شامل ہو تو آپ کو 10 ستارے، اس کے پہلے سبق پر 20 مزید، اور نکاح پروفائل کی تصدیق یا پہلے عطیے پر 30 ستارے۔ دوست کو 10 ستارے خوش آمدید کے۔ وال کی پوسٹ شیئر کریں تو ہر نئے کھولنے والے پر 1 ستارہ (روز زیادہ سے زیادہ 5)۔',
        'Copied' => 'کاپی ہو گیا',
        'Copy link' => 'لنک کاپی کریں',
        'Assalamu alaikum! Quran classes, Islamic courses and more on Sallaamti, free. Join with my link:' => 'السلام علیکم! سلامتی پر قرآن کلاس، دینی کورس اور بہت کچھ مفت ہے۔ میرے لنک سے شامل ہوں:',
        'Code' => 'کوڈ',
        'friends joined' => 'دوست شامل ہوئے',
        'people opened your links' => 'لوگوں نے آپ کے لنک کھولے',
        "Today's tasks" => 'آج کے کام',
        'Today' => 'آج',
        'complete days in a row' => 'مکمل دن لگاتار',
        "MashaAllah! All of today's tasks are done:" => 'ماشاءاللہ! آج کے سب کام مکمل:',
        'bonus stars.' => 'ستارے بونس۔',
        'Finish them all for' => 'سب کام مکمل کریں تو',
        'bonus stars, and your streak grows. Missing one day a week does not break it.' => 'ستارے بونس، اور لگاتار دنوں کا سلسلہ بڑھتا ہے۔ ہفتے میں ایک دن چھوٹ جائے تو سلسلہ نہیں ٹوٹتا۔',
        "Today's hadith" => 'آج کی حدیث',
        "Today's verse" => 'آج کی آیت',
        "I've read it" => 'پڑھ لیا',
        "MashaAllah! Today's task is done." => 'ماشاءاللہ! آج کا کام مکمل ہو گیا۔',
        'Follow request sent.' => 'فالو کی درخواست بھیج دی گئی۔',
        'You are now following.' => 'آپ اب فالو کر رہے ہیں۔',
        'Blocked.' => 'بلاک کر دیا گیا۔',
        'Unblocked.' => 'بلاک ختم کر دیا گیا۔',
        'Their posts will no longer show on your Wall.' => 'ان کی پوسٹس اب آپ کی وال پر نہیں آئیں گی۔',
        'Unmuted.' => 'میوٹ ختم کر دیا گیا۔',
    ];

    public function up(): void
    {
        foreach (self::TEXT as $key => $value) {
            // Never overwrite a translation someone already set for a common word.
            Translation::firstOrCreate(['locale' => 'ur', 'group' => 'db', 'key' => $key], ['value' => $value]);
        }
        Translation::forgetCachedTranslations('ur');
    }

    public function down(): void
    {
        Translation::forgetCachedTranslations('ur');
    }
};
