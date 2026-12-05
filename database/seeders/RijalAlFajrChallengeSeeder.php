<?php

namespace Database\Seeders;

use App\Models\Challenge;
use Illuminate\Database\Seeder;

// First challenge (owner "TC1 OK", 2 Dec 2026). Run once on deploy:
// php artisan db:seed --class=RijalAlFajrChallengeSeeder --force
// Safe to re-run: updates the text, never touches participants.
class RijalAlFajrChallengeSeeder extends Seeder
{
    public function run(): void
    {
        Challenge::updateOrCreate(['slug' => 'rijal-al-fajr'], [
            'title' => 'رجال الفجر: 40 دن فجر باجماعت',
            'title_en' => 'Rijal al-Fajr: 40 days of Fajr in congregation',
            'description' => 'جب ساری دنیا سو رہی ہوتی ہے تو فجر پکارتی ہے۔ اپنے بچوں کے ساتھ فجر کی نماز مسجد میں ادا کریں، اور روز یہاں ٹک لگائیں، یہاں تک کہ فجر سے عشاء تک یہ ہماری نسلوں کی عادت بن جائے۔ آپ کی گنتی صرف آپ دیکھتے ہیں؛ سب کو صرف مل کر کی تعداد دکھائی جاتی ہے۔',
            'why_text' => 'یقیناً فجر کے وقت قرآن کا پڑھا جانا مشہود ہے',
            'why_ref' => 'سورۃ بنی اسرائیل (۱۷)، آیت ۷۸، ترجمہ: بیان القرآن',
            'cover_path' => 'images/challenges/rijal-al-fajr.jpg',
            'category' => 'fajr',
            'starts_on' => '2026-12-02',
            'ends_on' => '2027-01-31',
            'target_days' => 40,
            'window_type' => 'fajr',
            'checkin_label' => 'الحمدللہ، آج فجر باجماعت ادا کی',
            // English app (30 Nov / 2 Dec 2026: English app showed Urdu).
            'description_en' => 'When the whole world is asleep, Fajr calls. Pray Fajr in the mosque with your children and tick here every day, until from Fajr to Isha it becomes the habit of our generations. Only you see your own count; everyone else sees only the total together.',
            'why_text_en' => 'Indeed, the recitation of the Quran at dawn is ever witnessed.',
            'why_ref_en' => 'Surah Al-Isra (17), verse 78, translation: Sahih International',
            'checkin_label_en' => 'Alhamdulillah, I prayed Fajr in congregation today',
            // Rules, one per line, shown in both languages (owner, 5 Dec 2026).
            'rules' => implode("\n", [
                'فجر کی نماز مسجد میں باجماعت پڑھیں۔ ہو سکے تو بچوں کو ساتھ لے کر جائیں۔',
                'ٹک دن میں ایک بار لگتا ہے، صبح 4:30 سے 8:00 بجے کے درمیان۔',
                'ٹک صرف اسی دن لگائیں جس دن واقعی باجماعت نماز پڑھی ہو۔ یہ آپ اور اللہ کے درمیان ہے۔',
                'کوئی دن رہ جائے تو ہمت نہ ہاریں، اگلے دن سے پھر شروع کریں۔ گنتی کل دنوں کی ہوتی ہے، لگاتار ہونا شرط نہیں۔',
                '40 دن پورے ہونے پر آپ کا ہدف مکمل ہو جاتا ہے۔',
                'آپ کی گنتی صرف آپ دیکھ سکتے ہیں۔ باقی سب کو صرف مجموعی تعداد نظر آتی ہے۔',
            ]),
            'rules_en' => implode("\n", [
                'Pray Fajr in congregation at the mosque. Take your children along if you can.',
                'You can tick once a day, between 4:30 and 8:00 in the morning.',
                'Tick only on the days you actually prayed in congregation. This is between you and Allah.',
                'Missed a day? Don\'t give up, start again the next day. Total days count, they don\'t have to be in a row.',
                'Your goal is complete once you reach 40 days.',
                'Only you can see your own count. Everyone else sees only the total.',
            ]),
            'whatsapp_group_url' => Challenge::OFFICIAL_WHATSAPP_GROUP,
            'is_worship' => true,
            'sort_order' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);
    }
}
