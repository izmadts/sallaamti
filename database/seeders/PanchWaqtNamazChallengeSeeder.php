<?php

namespace Database\Seeders;

use App\Models\Challenge;
use Illuminate\Database\Seeder;

// The 5 daily prayers challenge: one tick a day, 40 days (owner decision 4,
// 5 Dec 2026). Finishing it is one of the conditions to become a volunteer.
// Run on deploy: php artisan db:seed --class=PanchWaqtNamazChallengeSeeder --force
// Safe to re-run: updates the text, never touches participants.
// The verse translations are copied from quran.com (An-Nisa 4:103):
// Fateh Muhammad Jalandhari (234) and Saheeh International (20).
class PanchWaqtNamazChallengeSeeder extends Seeder
{
    public function run(): void
    {
        Challenge::updateOrCreate(['slug' => 'panch-waqt-namaz'], [
            'title' => 'پانچ وقت نماز: 40 دن',
            'title_en' => '5 daily prayers: 40 days',
            'description' => 'پانچوں نمازیں ان کے وقت پر ادا کریں اور روز رات کو یہاں ایک ٹک لگائیں۔ 40 دن پورے ہونے پر چیلنج مکمل ہو جاتا ہے۔ سلامتی کا رضاکار بننے کے لیے یہ چیلنج مکمل کرنا ضروری ہے۔ آپ کی گنتی صرف آپ دیکھتے ہیں۔',
            'description_en' => 'Pray all five prayers on time and tick here once a day. The challenge is complete after 40 days. Finishing it is needed to become a Sallaamti volunteer. Only you see your own count.',
            'why_text' => 'بےشک نماز کا مومنوں پر اوقات (مقررہ) میں ادا کرنا فرض ہے',
            'why_ref' => 'سورۃ النساء (۴)، آیت ۱۰۳، ترجمہ: فتح محمد جالندھری',
            'why_text_en' => 'Indeed, prayer has been decreed upon the believers a decree of specified times.',
            'why_ref_en' => 'Surah An-Nisa (4), verse 103, translation: Saheeh International',
            'category' => 'namaz',
            'starts_on' => '2026-12-06',
            'ends_on' => null, // always open: anyone can start their 40 days
            'target_days' => 40,
            'window_type' => 'any',
            'checkin_label' => 'الحمدللہ، آج پانچوں نمازیں وقت پر ادا کیں',
            'checkin_label_en' => 'Alhamdulillah, I prayed all five prayers on time today',
            'rules' => implode("\n", [
                'دن میں ایک ٹک لگتا ہے، جب اس دن کی پانچوں نمازیں ادا ہو جائیں۔',
                'ٹک صرف اسی دن لگائیں جس دن واقعی پانچوں نمازیں پڑھی ہوں۔ یہ آپ اور اللہ کے درمیان ہے۔',
                'کوئی دن رہ جائے تو ہمت نہ ہاریں۔ گنتی کل دنوں کی ہوتی ہے، لگاتار ہونا شرط نہیں۔',
                '40 دن پورے ہونے پر چیلنج مکمل ہو جاتا ہے۔',
                'آپ کی گنتی صرف آپ دیکھ سکتے ہیں۔ اس پر ستارے نہیں ملتے، کیونکہ عبادت کا اجر اللہ کے پاس ہے۔',
            ]),
            'rules_en' => implode("\n", [
                'Tick once a day, after you have prayed all five prayers of that day.',
                'Tick only on the days you really prayed all five. This is between you and Allah.',
                "Missed a day? Don't give up. Total days count, they don't have to be in a row.",
                'The challenge is complete after 40 days.',
                'Only you can see your count. There are no stars for it, because the reward for worship is with Allah.',
            ]),
            'whatsapp_group_url' => Challenge::OFFICIAL_WHATSAPP_GROUP,
            'is_worship' => true,
            'sort_order' => 2,
            'is_published' => true,
            'published_at' => now(),
        ]);
    }
}
